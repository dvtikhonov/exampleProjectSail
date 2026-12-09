<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Application\UseCase\Rematch;

use App\Modules\SchedulePhoto\Application\Contract\SchedulePhotoCatalogScopeBuilderInterface;
use App\Modules\SchedulePhoto\Application\Contract\SchedulePhotoRematchInterface;
use App\Modules\SchedulePhoto\Application\Contract\SchedulePhotoRunAccessInterface;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoDiscardedRowDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoRunPatchDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoScheduleIssueDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoScheduleMatchedDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoScheduleResultDto;
use App\Modules\SchedulePhoto\Domain\Enum\SchedulePhotoLineDecision;
use App\Modules\SchedulePhoto\Domain\Enum\SchedulePhotoMatchIssueCode;
use App\Modules\SchedulePhoto\Domain\Enum\SchedulePhotoRunStatus;
use App\Modules\SchedulePhoto\Domain\Exception\SchedulePhotoDomainException;
use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoRetrievedLineRecord;
use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoRunRecord;
use App\Modules\SchedulePhoto\Domain\Repository\SchedulePhotoRunRepositoryInterface;
use App\Modules\SchedulePhoto\Domain\Service\SchedulePhotoLineRetriever;

/**
 * Сопоставляет сохранённые наблюдения OCR с блюдами scope и пишет снимок прогона.
 */
final class SchedulePhotoRematcher implements SchedulePhotoRematchInterface
{
    public function __construct(
        private readonly SchedulePhotoRunRepositoryInterface $runs,
        private readonly SchedulePhotoRunAccessInterface $access,
        private readonly SchedulePhotoCatalogScopeBuilderInterface $catalogScope,
        private readonly SchedulePhotoLineRetriever $retriever,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function rematch(string $runId): SchedulePhotoRunRecord
    {
        $run = $this->runs->findById($runId);
        if ($run === null) {
            throw new SchedulePhotoDomainException('Прогон SchedulePhoto не найден.', 404);
        }

        $this->assertWritableStatus($run);

        if ($run->observations === null) {
            throw new SchedulePhotoDomainException(
                'У прогона нет наблюдений OCR для повторного сопоставления.',
                409,
            );
        }

        $scope = $this->catalogScope->build($run->baseUrl, $run->restaurantId, $run->categoryIds);
        $snapshot = $this->snapshot($run, $this->retriever->retrieve($run->observations, $scope));

        return $this->access->updateOrConflict(
            $runId,
            SchedulePhotoRunPatchDto::change(
                status: SchedulePhotoRunStatus::Matched,
                matchResult: $snapshot['match'],
                discarded: $snapshot['discarded'],
                errorMessage: null,
            ),
            [$run->status],
            'Статус прогона изменился, сопоставление не записано.',
        );
    }

    /**
     * {@inheritDoc}
     */
    public function rematchOwned(string $runId, int $actorMaxUserId): SchedulePhotoRunRecord
    {
        $run = $this->access->findOwnedOrFail($runId, $actorMaxUserId);

        if ($run->status !== SchedulePhotoRunStatus::Matched) {
            throw new SchedulePhotoDomainException(
                'Повторное сопоставление доступно только при status=matched.',
                409,
            );
        }

        if ($run->observations === null) {
            throw new SchedulePhotoDomainException(
                'У прогона нет наблюдений OCR для повторного сопоставления.',
                409,
            );
        }

        return $this->rematch($runId);
    }

    /**
     * applying и applied не перезаписываются. Остальные статусы, кроме первого прохода и matched, тоже.
     *
     * @throws SchedulePhotoDomainException
     */
    private function assertWritableStatus(SchedulePhotoRunRecord $run): void
    {
        if ($run->status === SchedulePhotoRunStatus::Applying
            || $run->status === SchedulePhotoRunStatus::Applied) {
            throw new SchedulePhotoDomainException(
                'Повторное сопоставление недоступно для этого статуса.',
                409,
            );
        }

        if ($run->status !== SchedulePhotoRunStatus::OcrRunning
            && $run->status !== SchedulePhotoRunStatus::Matched) {
            throw new SchedulePhotoDomainException(
                'Повторное сопоставление недоступно для этого статуса.',
                409,
            );
        }
    }

    /**
     * matched → отчёт match. not_found и ambiguous → issues и discarded.
     * skipped (день вне окна) остаётся только в discarded.
     *
     * @param  list<SchedulePhotoRetrievedLineRecord>  $lines
     * @return array{
     *     match: SchedulePhotoScheduleResultDto,
     *     discarded: list<SchedulePhotoDiscardedRowDto>
     * }
     */
    private function snapshot(SchedulePhotoRunRecord $run, array $lines): array
    {
        $matched = [];
        $issues = [];
        $discarded = [];

        foreach ($lines as $line) {
            if ($line->decision === SchedulePhotoLineDecision::Matched && $line->dish !== null) {
                $matched[] = new SchedulePhotoScheduleMatchedDto(
                    rawTitle: $line->rawTitle,
                    dishId: $line->dish->id,
                    dishName: $line->dish->name,
                    categoryId: $line->dish->categoryId,
                    categoryName: $line->dish->categoryName,
                    dates: $line->dates,
                );

                continue;
            }

            if ($line->decision === SchedulePhotoLineDecision::NotFound
                || $line->decision === SchedulePhotoLineDecision::Ambiguous) {
                $code = $line->decision === SchedulePhotoLineDecision::Ambiguous
                    ? SchedulePhotoMatchIssueCode::DishAmbiguous
                    : SchedulePhotoMatchIssueCode::DishNotFound;
                $defaultMessage = $code === SchedulePhotoMatchIssueCode::DishAmbiguous
                    ? 'Несколько кандидатов в scope.'
                    : 'Нет однозначного блюда в scope.';
                $issues[] = new SchedulePhotoScheduleIssueDto(
                    code: $code,
                    message: $line->reason ?? $defaultMessage,
                    rawTitle: $line->rawTitle,
                    dates: $line->dates,
                );
                $discarded[] = new SchedulePhotoDiscardedRowDto(
                    rawTitle: $line->rawTitle,
                    reason: $code->value,
                    dates: $line->dates,
                    note: $line->decision === SchedulePhotoLineDecision::NotFound ? $line->reason : null,
                    aliasTitle: $line->aliasFragment,
                );

                continue;
            }

            if ($line->decision === SchedulePhotoLineDecision::Skipped) {
                $discarded[] = new SchedulePhotoDiscardedRowDto(
                    rawTitle: $line->rawTitle,
                    reason: $line->reason ?? 'out_of_window',
                    dates: $line->dates,
                );
            }
        }

        return [
            'match' => new SchedulePhotoScheduleResultDto(
                matchedCount: count($matched),
                matched: $matched,
                issues: $issues,
                dateFrom: $run->dateFrom,
                dateTo: $run->dateTo,
            ),
            'discarded' => $discarded,
        ];
    }
}
