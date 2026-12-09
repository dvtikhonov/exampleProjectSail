<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Application\Dto;

use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoObservationRecord;

/**
 * Колбэк sidecar после vision OCR.
 *
 * Успех нового контракта — observations. Старое тело entries ещё принимается
 * (exact-match), чтобы уже запущенный прогон не оборвался. Ошибка vision — error.
 */
readonly class SchedulePhotoOcrCallbackDto
{
    /**
     * @param  list<array{raw_title: string, dates: list<string>}>|null  $entries
     * @param  list<SchedulePhotoDiscardedRowDto>  $discarded  строки старого контракта, отброшенные LLM до match
     * @param  list<SchedulePhotoObservationRecord>|null  $observations  сырые строки нового контракта
     */
    public function __construct(
        public string $runId,
        public ?array $entries = null,
        public ?string $error = null,
        public array $discarded = [],
        public ?array $observations = null,
    ) {}
}
