<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Application\Dto;

/**
 * Handshake-запрос к sidecar OCR (POST /schedule-ocr).
 *
 * Каталог и словарь алиасов sidecar не получает: их применяет PHP при retrieval.
 */
readonly class SchedulePhotoOcrStartDto
{
    /**
     * @param  list<int>  $categoryIds
     * @param  string  $photoKey  относительный ключ от корня диска local
     * @param  string  $photoMimeType  image/jpeg|png|gif|webp
     */
    public function __construct(
        public string $runId,
        public string $photoKey,
        public string $dateFrom,
        public string $dateTo,
        public int $restaurantId,
        public array $categoryIds,
        public string $photoMimeType = 'image/jpeg',
    ) {}

    /**
     * Тело POST /schedule-ocr. Секрет уходит заголовком, байты фото sidecar читает сам.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'run_id' => $this->runId,
            'photo_key' => $this->photoKey,
            'photo_mime_type' => $this->photoMimeType,
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'restaurant_id' => $this->restaurantId,
            'category_ids' => $this->categoryIds,
        ];
    }
}
