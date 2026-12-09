<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Domain\Service;

use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoScheduleEntryDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoScheduleResultDto;

/**
 * Разбор сохранённого match_result в entries для повторного match и apply.
 *
 * Старый снимок exact-match включает issues, чтобы PhotoText вернул их в отчёте.
 * Новый снимок observations передаёт только каноны matched.
 */
final class SchedulePhotoStoredMatchEntries
{
    /**
     * Entries для schedule/apply.
     *
     * При $includeIssues = false в тело попадают только каноны matched.
     * Неразрешённые строки нового снимка остаются в issues и discarded прогона.
     *
     * @return list<SchedulePhotoScheduleEntryDto>
     */
    public function fromMatchResult(
        SchedulePhotoScheduleResultDto $matchResult,
        bool $includeIssues = true,
    ): array {
        $entries = [];

        foreach ($matchResult->matched as $row) {
            $name = trim($row->dishName !== '' ? $row->dishName : $row->rawTitle);
            if ($name === '') {
                continue;
            }
            $entries[] = new SchedulePhotoScheduleEntryDto(
                name: $name,
                dates: $this->normalizeDates($row->dates),
            );
        }

        if (! $includeIssues) {
            return $entries;
        }

        foreach ($matchResult->issues as $row) {
            $name = trim($row->rawTitle);
            if ($name === '') {
                continue;
            }
            $entries[] = new SchedulePhotoScheduleEntryDto(
                name: $name,
                dates: $this->normalizeDates($row->dates),
            );
        }

        return $entries;
    }

    /**
     * @return list<string>
     */
    public function normalizeDates(mixed $dates): array
    {
        if (! is_array($dates)) {
            return [];
        }

        $normalized = [];
        foreach ($dates as $date) {
            if (! is_string($date)) {
                continue;
            }
            $trimmed = trim($date);
            if ($trimmed !== '') {
                $normalized[] = $trimmed;
            }
        }

        return array_values(array_unique($normalized));
    }
}
