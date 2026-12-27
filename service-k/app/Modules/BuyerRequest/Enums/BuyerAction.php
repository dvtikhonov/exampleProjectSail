<?php

declare(strict_types=1);

namespace App\Modules\BuyerRequest\Enums;

use App\Modules\Shared\DTO\RemainingPositionsCopy;

/**
 * Действие, которое кабинет просит у покупателя на текущем шаге.
 */
enum BuyerAction: string
{
    case WaitMatching = 'wait_matching';
    case DownloadInvoice = 'download_invoice';
    case PayInvoice = 'pay_invoice';

    /**
     * Готовая подпись для списка «От вас сейчас нужно».
     */
    public function label(int $remainingCount = 0): string
    {
        return match ($this) {
            self::WaitMatching => RemainingPositionsCopy::waitMatchingActionLabel($remainingCount),
            self::DownloadInvoice => 'Скачать счёт',
            self::PayInvoice => 'Оплатить по счёту',
        };
    }
}
