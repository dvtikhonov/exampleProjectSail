<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Domain\Record;

/**
 * Сырое наблюдение OCR до сопоставления с каталогом.
 *
 * reason задан у строки вне сопоставления (день вне окна).
 */
readonly class SchedulePhotoObservationRecord
{
    /**
     * @param  list<string>  $dates  Даты Y-m-d, в которые строка встретилась на фото.
     */
    public function __construct(
        public string $rawTitle,
        public array $dates,
        public ?string $reason = null,
    ) {}

    /**
     * @return array{raw_title: string, dates: list<string>, reason: string|null}
     */
    public function toArray(): array
    {
        return [
            'raw_title' => $this->rawTitle,
            'dates' => $this->dates,
            'reason' => $this->reason,
        ];
    }
}
