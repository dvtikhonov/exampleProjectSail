<?php

declare(strict_types=1);

namespace App\Modules\Shared\Enums;

/**
 * Демо-пресеты кабинета: переключают статусы обработки и оплаты.
 */
enum DemoPreset: string
{
    case Matching = 'matching';
    case PartialUnpaid = 'partial-unpaid';
    case OfferReadyUnpaid = 'offer-ready-unpaid';
    case PaidFulfilling = 'paid-fulfilling';

    /**
     * Пресет по умолчанию показывает учебный order.json как есть.
     */
    public static function default(): self
    {
        return self::PartialUnpaid;
    }

    /**
     * Допустимые значения query-параметра demo.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $preset): string => $preset->value,
            self::cases(),
        );
    }

    /**
     * Подпись пресета для переключателя демо.
     */
    public function label(): string
    {
        return match ($this) {
            self::Matching => 'Идёт подбор товаров',
            self::PartialUnpaid => 'Частичное предложение, не оплачено',
            self::OfferReadyUnpaid => 'Предложение готово, не оплачено',
            self::PaidFulfilling => 'Оплачено, готовим отгрузку',
        };
    }
}
