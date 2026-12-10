<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Application\Dto;

/**
 * Строка discarded (LLM до match): raw_title, reason, даты с фото.
 *
 * note и alias_title остаются у сырой строки, которая ещё хранится целиком:
 * алиас пишется только на один кусок без канона.
 */
readonly class SchedulePhotoDiscardedRowDto
{
    /**
     * @param  list<string>  $dates
     */
    public function __construct(
        public string $rawTitle,
        public string $reason,
        public array $dates = [],
        public ?string $note = null,
        public ?string $aliasTitle = null,
    ) {}

    /**
     * @return array{raw_title: string, reason: string, dates: list<string>, note?: string, alias_title?: string}
     */
    public function toArray(): array
    {
        $payload = [
            'raw_title' => $this->rawTitle,
            'reason' => $this->reason,
            'dates' => $this->dates,
        ];
        if ($this->note !== null && $this->note !== '') {
            $payload['note'] = $this->note;
        }
        if ($this->aliasTitle !== null && $this->aliasTitle !== '') {
            $payload['alias_title'] = $this->aliasTitle;
        }

        return $payload;
    }
}
