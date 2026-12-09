<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Application\UseCase\Discarded;

use App\Modules\SchedulePhoto\Application\Contract\SchedulePhotoCatalogScopeBuilderInterface;
use App\Modules\SchedulePhoto\Application\Contract\SchedulePhotoDiscardedResolverInterface;
use App\Modules\SchedulePhoto\Application\Contract\SchedulePhotoRematchInterface;
use App\Modules\SchedulePhoto\Application\Contract\SchedulePhotoRunAccessInterface;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoCatalogScopeDishDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoDiscardedRowDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoResolveDiscardedDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoResolveResultDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoRunPatchDto;
use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoAliasDictionaryInterface;
use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoAliasesWriterInterface;
use App\Modules\SchedulePhoto\Domain\Enum\SchedulePhotoRunStatus;
use App\Modules\SchedulePhoto\Domain\Exception\SchedulePhotoDomainException;
use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoObservationRecord;
use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoRunRecord;
use App\Modules\SchedulePhoto\Domain\Service\SchedulePhotoCompoundLineSplitter;
use App\Modules\SchedulePhoto\Domain\Service\SchedulePhotoScopeDishLookup;
use App\Modules\SchedulePhoto\Domain\Service\SchedulePhotoSignificantTokens;
use App\Modules\SchedulePhoto\Domain\Service\SchedulePhotoStoredMatchEntries;
use DateTimeImmutable;
use Throwable;

/**
 * Human-resolve discarded: канон и даты, алиас, затем полный rematch наблюдений.
 *
 * Владение прогоном и CAS-запись — через SchedulePhotoRunAccessInterface.
 * Одинаковый нормализованный сырой текст закрывается одним проходом retrieval.
 */
final class SchedulePhotoDiscardedResolver implements SchedulePhotoDiscardedResolverInterface
{
    private readonly SchedulePhotoCompoundLineSplitter $splitter;

    public function __construct(
        private readonly SchedulePhotoRunAccessInterface $access,
        private readonly SchedulePhotoAliasDictionaryInterface $aliasDictionary,
        private readonly SchedulePhotoAliasesWriterInterface $aliasesWriter,
        private readonly SchedulePhotoCatalogScopeBuilderInterface $catalogScope,
        private readonly SchedulePhotoRematchInterface $rematcher,
        private readonly SchedulePhotoStoredMatchEntries $storedMatchEntries,
        private readonly SchedulePhotoScopeDishLookup $scopeDishLookup,
    ) {
        $this->splitter = new SchedulePhotoCompoundLineSplitter(
            $aliasDictionary,
            $scopeDishLookup,
            new SchedulePhotoSignificantTokens($aliasDictionary),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function resolveDiscarded(SchedulePhotoResolveDiscardedDto $dto, int $actorMaxUserId): SchedulePhotoResolveResultDto
    {
        $run = $this->access->findOwnedOrFail($dto->runId, $actorMaxUserId);

        if ($run->status !== SchedulePhotoRunStatus::Matched) {
            throw new SchedulePhotoDomainException(
                'Разрешить отброшенную строку можно только при status=matched.',
                409,
            );
        }

        $rawTitle = trim($dto->rawTitle);
        if ($rawTitle === '') {
            throw new SchedulePhotoDomainException('Укажите raw_title отброшенной строки.', 422);
        }

        $discardedRow = $this->findDiscarded($run, $rawTitle);
        $dishName = $this->dishName($dto, $rawTitle);
        $dates = $this->datesForResolvedDiscarded($run->dateFrom, $run->dateTo, $discardedRow, $dto->dates);

        if ($run->observations === null) {
            throw new SchedulePhotoDomainException(
                'У прогона нет наблюдений OCR для повторного сопоставления.',
                409,
            );
        }

        $scope = $this->catalogScope->build($run->baseUrl, $run->restaurantId, $run->categoryIds);
        $canonInScope = $this->scopeDishLookup->findScopeDishName($scope, $dishName);
        if ($canonInScope === null) {
            throw new SchedulePhotoDomainException(
                'Блюдо «'.$dishName.'» нет в выбранных категориях каталога.',
                422,
            );
        }

        $patchedObservations = $this->observationsWithManualDates(
            $run->observations,
            $rawTitle,
            $dates,
            $run->dateFrom,
            $run->dateTo,
        );
        if ($patchedObservations !== null) {
            $this->access->updateOrConflict(
                $dto->runId,
                SchedulePhotoRunPatchDto::change(observations: $patchedObservations),
                [SchedulePhotoRunStatus::Matched],
                'Разрешить отброшенную строку можно только при status=matched.',
            );
        }

        $this->persistAlias($dto, $rawTitle, $canonInScope, $scope);

        return new SchedulePhotoResolveResultDto(
            run: $this->rematcher->rematch($dto->runId),
        );
    }

    /**
     * Канон из тела запроса или из словаря, если dish_name не передали.
     *
     * @throws SchedulePhotoDomainException
     */
    private function dishName(SchedulePhotoResolveDiscardedDto $dto, string $rawTitle): string
    {
        $dishName = $dto->dishName !== null ? trim($dto->dishName) : '';
        if ($dishName === '') {
            $fromAlias = $this->aliasDictionary->resolveCanon($rawTitle);
            $dishName = $fromAlias !== null ? trim($fromAlias) : '';
        }

        if ($dishName === '') {
            throw new SchedulePhotoDomainException(
                'Нет канона: укажите dish_name или добавьте алиас в словарь.',
                422,
            );
        }

        return $dishName;
    }

    /**
     * Первая отброшенная строка с тем же raw_title.
     * OCR-complete запрещает дубли; для legacy берётся первая совпавшая.
     *
     * @throws SchedulePhotoDomainException
     */
    private function findDiscarded(SchedulePhotoRunRecord $run, string $rawTitle): SchedulePhotoDiscardedRowDto
    {
        foreach ($run->discarded as $row) {
            if (trim($row->rawTitle) === $rawTitle) {
                return $row;
            }
        }

        throw new SchedulePhotoDomainException('Строка не найдена среди отброшенных.', 422);
    }

    /**
     * Ручной dish_name пишется в словарь до retrieval.
     * Составная строка не становится одним алиасом: пишется только кусок без канона.
     * Сбой записи не запускает rematch: снимок match остаётся прежним.
     *
     * @param  list<SchedulePhotoCatalogScopeDishDto>  $scope
     *
     * @throws SchedulePhotoDomainException
     */
    private function persistAlias(
        SchedulePhotoResolveDiscardedDto $dto,
        string $rawTitle,
        string $canonInScope,
        array $scope,
    ): void {
        if ($dto->dishName === null || trim($dto->dishName) === '') {
            return;
        }

        $split = $this->splitter->split($rawTitle, $scope);
        if ($split->isComplete()) {
            return;
        }

        $aliasTitle = $rawTitle;
        if ($split->blocksWholeAlias()) {
            if ($split->aliasFragment === null || trim($split->aliasFragment) === '') {
                throw new SchedulePhotoDomainException(
                    $split->note ?? 'Алиас на всю строку не записывается.',
                    422,
                );
            }
            $aliasTitle = $split->aliasFragment;
        }

        try {
            $this->aliasesWriter->upsertPair($aliasTitle, $canonInScope);
        } catch (Throwable $e) {
            throw new SchedulePhotoDomainException(
                'Не удалось сохранить пару в phototext-dish-aliases.md: '.$e->getMessage(),
                500,
            );
        }
    }

    /**
     * Ручные даты попадают в наблюдения без даты внутри окна.
     * Строки, у которых дата с фото уже есть, не перезаписываются.
     * null — наблюдение менять не нужно.
     *
     * @param  list<SchedulePhotoObservationRecord>  $observations
     * @param  list<string>  $dates
     * @return list<SchedulePhotoObservationRecord>|null
     */
    private function observationsWithManualDates(
        array $observations,
        string $rawTitle,
        array $dates,
        string $dateFrom,
        string $dateTo,
    ): ?array {
        $key = $this->aliasDictionary->normalizeKey($rawTitle);
        $matchableIndexes = [];
        foreach ($observations as $index => $observation) {
            if ($this->sameMatchableTitle($observation, $rawTitle, $key)) {
                $matchableIndexes[] = $index;
            }
        }

        if ($matchableIndexes === []) {
            $appended = $observations;
            $appended[] = new SchedulePhotoObservationRecord($rawTitle, $dates);

            return $appended;
        }

        $changed = false;
        $next = $observations;
        foreach ($matchableIndexes as $index) {
            $observation = $observations[$index];
            if ($this->inWindowDates($dateFrom, $dateTo, $observation->dates) !== []) {
                continue;
            }

            $next[$index] = new SchedulePhotoObservationRecord(
                rawTitle: $observation->rawTitle,
                dates: $dates,
                reason: $observation->reason,
            );
            $changed = true;
        }

        return $changed ? $next : null;
    }

    /**
     * Сопоставление по нормализованному ключу, чтобы одинаковые надписи получили одни даты.
     * Пустой ключ сравнивается только с точным текстом.
     */
    private function sameMatchableTitle(
        SchedulePhotoObservationRecord $observation,
        string $rawTitle,
        string $key,
    ): bool {
        if ($this->skipReason($observation->reason) !== null) {
            return false;
        }

        if ($key === '') {
            return trim($observation->rawTitle) === $rawTitle;
        }

        return $this->aliasDictionary->normalizeKey($observation->rawTitle) === $key;
    }

    /**
     * Пустой reason — строка внутри сопоставления. День вне окна не трогаем.
     */
    private function skipReason(?string $reason): ?string
    {
        if ($reason === null) {
            return null;
        }

        $trimmed = trim($reason);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param  list<string>  $dates
     * @return list<string>
     */
    private function inWindowDates(string $dateFrom, string $dateTo, array $dates): array
    {
        $inside = [];
        foreach ($this->storedMatchEntries->normalizeDates($dates) as $date) {
            if ($date >= $dateFrom && $date <= $dateTo) {
                $inside[] = $date;
            }
        }

        return array_values(array_unique($inside));
    }

    /**
     * Даты resolve: дни с фото на discarded, если OCR их сохранил.
     * Иначе — даты из запроса (ручной выбор дня). Все дни окна сами не подставляются.
     *
     * @param  list<string>  $requestedDates
     * @return list<string>
     */
    private function datesForResolvedDiscarded(
        string $dateFrom,
        string $dateTo,
        SchedulePhotoDiscardedRowDto $discardedRow,
        array $requestedDates,
    ): array {
        $photoDates = $this->storedMatchEntries->normalizeDates($discardedRow->dates);
        if ($photoDates === []) {
            $requested = $this->assertDatesInWindow($dateFrom, $dateTo, $requestedDates);
            if ($this->isEntireWindow($dateFrom, $dateTo, $requested)) {
                throw new SchedulePhotoDomainException(
                    'У строки нет даты с фото. Укажите день заголовка группы, не все дни окна.',
                    422,
                );
            }

            return $requested;
        }

        $insideWindow = $this->inWindowDates($dateFrom, $dateTo, $photoDates);
        if ($insideWindow === []) {
            throw new SchedulePhotoDomainException(
                'Дата с фото вне окна '.$dateFrom.'…'.$dateTo.'.',
                422,
            );
        }

        return $insideWindow;
    }

    /**
     * @param  list<string>  $dates
     */
    private function isEntireWindow(string $dateFrom, string $dateTo, array $dates): bool
    {
        $expected = [];
        $cursor = new DateTimeImmutable($dateFrom);
        $end = new DateTimeImmutable($dateTo);

        while ($cursor <= $end) {
            $expected[] = $cursor->format('Y-m-d');
            $cursor = $cursor->modify('+1 day');
        }

        $actual = $dates;
        sort($actual);

        return $actual === $expected;
    }

    /**
     * @param  list<string>  $dates
     * @return list<string>
     */
    private function assertDatesInWindow(string $dateFrom, string $dateTo, array $dates): array
    {
        if ($dates === []) {
            throw new SchedulePhotoDomainException('Укажите хотя бы одну дату в окне графика.', 422);
        }

        $normalized = [];
        foreach ($dates as $date) {
            $trimmed = trim($date);
            if ($trimmed === '') {
                continue;
            }
            if (
                DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed) === false
                || $trimmed < $dateFrom
                || $trimmed > $dateTo
            ) {
                throw new SchedulePhotoDomainException(
                    'Дата '.$trimmed.' вне окна '.$dateFrom.'…'.$dateTo.'.',
                    422,
                );
            }
            $normalized[] = $trimmed;
        }

        $normalized = array_values(array_unique($normalized));
        if ($normalized === []) {
            throw new SchedulePhotoDomainException('Укажите хотя бы одну дату в окне графика.', 422);
        }

        return $normalized;
    }
}
