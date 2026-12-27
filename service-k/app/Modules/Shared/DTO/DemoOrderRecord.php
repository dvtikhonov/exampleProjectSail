<?php

declare(strict_types=1);

namespace App\Modules\Shared\DTO;

use App\Modules\Shared\Enums\Currency;

/**
 * Снимок учебной заявки из order.json без демо-пресета.
 *
 * paymentStatus хранит значение файла после проверки unpaid|paid.
 * Экран оплаты в демо задаёт пресет, это поле на кабинет не влияет.
 */
final readonly class DemoOrderRecord
{
    /**
     * @param  list<DemoItemRecord>  $items
     */
    public function __construct(
        public string $number,
        public string $paymentStatus,
        public int $processedCount,
        public int $totalCount,
        public Currency $currency,
        public int $totalKopecks,
        public PayerRecord $payer,
        public InvoiceRecord $invoice,
        public array $items,
        public string $processingNote,
    ) {}
}
