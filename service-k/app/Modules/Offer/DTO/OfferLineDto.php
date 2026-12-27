<?php

declare(strict_types=1);

namespace App\Modules\Offer\DTO;

/**
 * Строка предложения: имя клиента и товар поставщика.
 */
final readonly class OfferLineDto
{
    public function __construct(
        public int $id,
        public string $clientName,
        public ?string $supplierName,
        public ?string $supplierSku,
        public int $quantity,
        public string $unit,
        public ?int $unitPriceKopecks,
        public ?string $unitPriceFormatted,
        public ?int $lineTotalKopecks,
        public ?string $lineTotalFormatted,
        public ?string $shippingEta,
        public string $status,
        public string $statusLabel,
    ) {}
}
