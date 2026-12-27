<?php

declare(strict_types=1);

namespace App\Modules\Shared\DTO;

use App\Modules\Shared\Enums\Currency;
use App\Modules\Shared\Enums\DemoPreset;

/**
 * Согласованное демо-состояние заявки для всех модулей.
 *
 * paymentStatus задаёт пресет, а не поле order.json.
 */
final readonly class DemoScenario
{
    /**
     * @param  list<DemoItemRecord>  $items
     */
    public function __construct(
        public DemoPreset $preset,
        public string $number,
        public string $processingStatus,
        public string $paymentStatus,
        public int $processedCount,
        public int $totalCount,
        public Currency $currency,
        public int $totalKopecks,
        public PayerRecord $payer,
        public InvoiceRecord $invoice,
        public array $items,
        public bool $invoiceAvailable,
        public ?string $invoiceUnavailableReason,
        public bool $totalIsPreliminary,
        public string $totalNote,
    ) {}
}
