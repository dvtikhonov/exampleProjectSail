<?php

declare(strict_types=1);

namespace App\Modules\Invoice\DTO;

/**
 * Мета учебного счёта и признак доступности скачивания.
 */
final readonly class InvoiceMetaDto
{
    public function __construct(
        public string $demo,
        public string $requestNumber,
        public bool $available,
        public ?string $unavailableReason,
        public string $number,
        public string $filename,
        public bool $isTraining,
        public string $note,
        public ?string $downloadUrl,
        public string $paymentStatus,
    ) {}
}
