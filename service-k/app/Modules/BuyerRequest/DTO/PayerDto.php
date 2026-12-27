<?php

declare(strict_types=1);

namespace App\Modules\BuyerRequest\DTO;

/**
 * Реквизиты плательщика для экрана заявки.
 */
final readonly class PayerDto
{
    public function __construct(
        public string $name,
        public string $inn,
        public string $kpp,
        public string $address,
        public string $email,
        public bool $isFictional,
        public string $note,
    ) {}
}
