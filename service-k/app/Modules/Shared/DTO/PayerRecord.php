<?php

declare(strict_types=1);

namespace App\Modules\Shared\DTO;

/**
 * Реквизиты плательщика из учебного order.json.
 */
final readonly class PayerRecord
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
