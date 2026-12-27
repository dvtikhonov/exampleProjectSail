<?php

declare(strict_types=1);

namespace App\Modules\Invoice\DTO;

/**
 * Файл счёта для HTTP-скачивания.
 */
final readonly class InvoiceFileDto
{
    public function __construct(
        public string $absolutePath,
        public string $downloadFilename,
        public string $mimeType,
    ) {}
}
