<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Domain\Service;

use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoAliasDictionaryInterface;
use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoObservationRecord;
use DateTimeImmutable;

/**
 * Склеивает наблюдения с одним нормализованным ключом и объединяет даты.
 *
 * Строка с reason (вне сопоставления) не смешивается со строкой без reason:
 * день вне окна не попадает в даты сопоставления.
 */
final class SchedulePhotoObservationAggregator
{
    public function __construct(
        private readonly SchedulePhotoAliasDictionaryInterface $aliasDictionary,
    ) {}

    /**
     * @param  list<SchedulePhotoObservationRecord>  $observations
     * @return list<SchedulePhotoObservationRecord>
     */
    public function aggregate(array $observations): array
    {
        /** @var array<string, array{rawTitle: string, dates: array<string, string>, reason: string|null}> $groups */
        $groups = [];
        /** @var list<string> $order */
        $order = [];

        foreach ($observations as $observation) {
            $reason = $this->skipReason($observation->reason);
            $key = $this->aliasDictionary->normalizeKey($observation->rawTitle)."\0".($reason ?? '');
            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'rawTitle' => trim($observation->rawTitle),
                    'dates' => [],
                    'reason' => $reason,
                ];
                $order[] = $key;
            }

            foreach ($observation->dates as $date) {
                $canonical = $this->canonicalDate($date);
                if ($canonical === null) {
                    continue;
                }
                $groups[$key]['dates'][$canonical] = $canonical;
            }
        }

        $aggregated = [];
        foreach ($order as $key) {
            $dates = array_values($groups[$key]['dates']);
            sort($dates, SORT_STRING);
            $aggregated[] = new SchedulePhotoObservationRecord(
                rawTitle: $groups[$key]['rawTitle'],
                dates: $dates,
                reason: $groups[$key]['reason'],
            );
        }

        return $aggregated;
    }

    /**
     * Пустой reason означает строку внутри сопоставления.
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
     * Оставляет только календарный Y-m-d. Мусор и несуществующие дни отбрасывает.
     */
    private function canonicalDate(string $value): ?string
    {
        $trimmed = trim($value);
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed);
        if ($parsed === false || $parsed->format('Y-m-d') !== $trimmed) {
            return null;
        }

        return $trimmed;
    }
}
