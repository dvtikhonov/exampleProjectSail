<?php

declare(strict_types=1);

namespace App\Modules\Offer\Enums;

/**
 * Состояние позиции предложения.
 */
enum OfferLineStatus: string
{
    case Matched = 'matched';
    case Pending = 'pending';

    /**
     * Подпись для покупателя. Pending не выглядит как ошибка или нулевая цена.
     */
    public function label(): string
    {
        return match ($this) {
            self::Matched => 'Подобрано',
            self::Pending => 'Ожидает подбора',
        };
    }
}
