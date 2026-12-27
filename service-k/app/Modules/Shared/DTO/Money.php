<?php

declare(strict_types=1);

namespace App\Modules\Shared\DTO;

use App\Modules\Shared\Enums\Currency;
use InvalidArgumentException;

/**
 * Денежная сумма в копейках. Экранные подписи считаются из этого значения.
 */
final readonly class Money
{
    /**
     * @throws InvalidArgumentException если сумма отрицательная
     */
    public function __construct(
        public int $kopecks,
        public Currency $currency = Currency::Rub,
    ) {
        if ($this->kopecks < 0) {
            throw new InvalidArgumentException('Сумма в копейках не может быть отрицательной.');
        }
    }

    /**
     * Сумма из необязательных копеек: null остаётся без цены.
     */
    public static function fromNullableKopecks(?int $kopecks, Currency $currency = Currency::Rub): ?self
    {
        if ($kopecks === null) {
            return null;
        }

        return new self($kopecks, $currency);
    }

    /**
     * Складывает две суммы одной валюты.
     */
    public function plus(self $other): self
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException('Нельзя складывать суммы в разных валютах.');
        }

        return new self($this->kopecks + $other->kopecks, $this->currency);
    }

    /**
     * Формат для покупателя: всегда с копейками, например «131 786,00 ₽» или «2 038,50 ₽».
     */
    public function format(): string
    {
        $rubles = intdiv($this->kopecks, 100);
        $remainder = $this->kopecks % 100;
        $grouped = number_format($rubles, 0, ',', ' ');

        return $grouped.','.str_pad((string) $remainder, 2, '0', STR_PAD_LEFT).' ₽';
    }
}
