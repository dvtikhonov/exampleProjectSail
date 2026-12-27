<?php

declare(strict_types=1);

namespace App\Modules\BuyerRequest\Enums;

/**
 * Статус оплаты. Живёт отдельно от обработки заявки.
 */
enum PaymentStatus: string
{
    case Unpaid = 'unpaid';
    case Paid = 'paid';

    /**
     * Подпись бейджа оплаты.
     */
    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Не оплачено',
            self::Paid => 'Оплачено',
        };
    }
}
