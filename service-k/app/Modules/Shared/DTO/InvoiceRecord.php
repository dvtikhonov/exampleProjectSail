<?php

declare(strict_types=1);

namespace App\Modules\Shared\DTO;

/**
 * Мета учебного счёта из order.json.
 */
final readonly class InvoiceRecord
{
    public function __construct(
        public string $number,
        public string $filename,
        public bool $isTraining,
        public string $note,
    ) {}
}
