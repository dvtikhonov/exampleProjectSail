<?php

declare(strict_types=1);

namespace App\Modules\BuyerRequest\DTO;

/**
 * Действие покупателя: код для ключа списка и готовая подпись с API.
 */
final readonly class BuyerActionDto
{
    public function __construct(
        public string $code,
        public string $label,
    ) {}
}
