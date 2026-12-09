<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Application\UseCase\Ocr;

use App\Modules\SchedulePhoto\Application\Contract\SchedulePhotoOcrCallbackInterface;
use App\Modules\SchedulePhoto\Application\Contract\SchedulePhotoRematchInterface;
use App\Modules\SchedulePhoto\Application\Contract\SchedulePhotoRunAccessInterface;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoDiscardedRowDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoOcrCallbackDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoRunPatchDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoScheduleEntryDto;
use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoPhotoTextClientInterface;
use App\Modules\SchedulePhoto\Domain\Enum\SchedulePhotoRunStatus;
use App\Modules\SchedulePhoto\Domain\Exception\SchedulePhotoDomainException;
use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoObservationRecord;
use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoRunRecord;
use App\Modules\SchedulePhoto\Domain\Repository\SchedulePhotoRunRepositoryInterface;
use Throwable;

/**
 * Колбэк sidecar: observations → retrieval в PHP, либо старые entries → schedule/match.
 */
final class SchedulePhotoOcrCompleter implements SchedulePhotoOcrCallbackInterface
{
    public function __construct(
        private readonly SchedulePhotoRunRepositoryInterface $runs,
        private readonly SchedulePhotoRunAccessInterface $access,
        private readonly SchedulePhotoPhotoTextClientInterface $photoText,
        private readonly SchedulePhotoRematchInterface $rematcher,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function completeOcr(SchedulePhotoOcrCallbackDto $dto): SchedulePhotoRunRecord
    {
        $run = $this->runs->findById($dto->runId);
        if ($run === null) {
            throw new SchedulePhotoDomainException('Прогон SchedulePhoto не найден.', 404);
        }

        if ($run->status !== SchedulePhotoRunStatus::OcrRunning) {
            throw new SchedulePhotoDomainException('Устаревший callback OCR.', 409);
        }

        $errorText = is_string($dto->error) ? trim($dto->error) : '';
        $hasError = $errorText !== '';
        $hasEntries = $dto->entries !== null;
        $hasObservations = $dto->observations !== null;
        if ((int) $hasError + (int) $hasEntries + (int) $hasObservations !== 1) {
            throw new SchedulePhotoDomainException(
                'Нужны observations, либо entries, либо error.',
                422,
            );
        }

        if ($hasError) {
            return $this->fail($dto->runId, $errorText, $dto->discarded);
        }

        if ($hasObservations) {
            return $this->completeFromObservations($dto);
        }

        return $this->completeFromEntries($dto, $run);
    }

    /**
     * Новый контракт: сохранить сырые строки и сопоставить их в PHP.
     *
     * @throws SchedulePhotoDomainException
     */
    private function completeFromObservations(SchedulePhotoOcrCallbackDto $dto): SchedulePhotoRunRecord
    {
        /** @var list<SchedulePhotoObservationRecord> $observations */
        $observations = $dto->observations ?? [];

        $this->access->updateOrConflict(
            $dto->runId,
            SchedulePhotoRunPatchDto::change(observations: $observations),
            [SchedulePhotoRunStatus::OcrRunning],
            'Устаревший callback OCR.',
        );

        try {
            return $this->rematcher->rematch($dto->runId);
        } catch (SchedulePhotoDomainException $exception) {
            if ($exception->statusCode() === 409 || $exception->statusCode() === 404) {
                throw $exception;
            }

            return $this->fail($dto->runId, $exception->getMessage());
        } catch (Throwable $exception) {
            return $this->fail($dto->runId, $exception->getMessage());
        }
    }

    /**
     * Старый контракт: entries уходят в exact-match PhotoText.
     */
    private function completeFromEntries(
        SchedulePhotoOcrCallbackDto $dto,
        SchedulePhotoRunRecord $run,
    ): SchedulePhotoRunRecord {
        /** @var list<array{raw_title: string, dates: list<string>}> $entries */
        $entries = $dto->entries ?? [];

        $matchEntries = [];
        foreach ($entries as $row) {
            $name = trim($row['raw_title']);
            if ($name === '') {
                continue;
            }
            $matchEntries[] = new SchedulePhotoScheduleEntryDto(
                name: $name,
                dates: $row['dates'],
            );
        }

        try {
            $result = $this->photoText->match(
                $run->baseUrl,
                $run->restaurantId,
                $run->categoryIds,
                $run->dateFrom,
                $run->dateTo,
                $matchEntries,
            );
        } catch (Throwable $exception) {
            return $this->fail($dto->runId, $exception->getMessage(), $dto->discarded);
        }

        return $this->access->updateOrConflict(
            $dto->runId,
            SchedulePhotoRunPatchDto::change(
                status: SchedulePhotoRunStatus::Matched,
                matchResult: $result,
                discarded: $dto->discarded,
                errorMessage: null,
            ),
            [SchedulePhotoRunStatus::OcrRunning],
            'Устаревший callback OCR.',
        );
    }

    /**
     * @param  list<SchedulePhotoDiscardedRowDto>|false  $discarded  false — колонку не трогать
     */
    private function fail(
        string $runId,
        string $message,
        array|false $discarded = false,
    ): SchedulePhotoRunRecord {
        return $this->access->updateOrConflict(
            $runId,
            SchedulePhotoRunPatchDto::change(
                status: SchedulePhotoRunStatus::Failed,
                discarded: $discarded,
                errorMessage: mb_substr(trim($message), 0, 2000),
            ),
            [SchedulePhotoRunStatus::OcrRunning],
            'Устаревший callback OCR.',
        );
    }
}
