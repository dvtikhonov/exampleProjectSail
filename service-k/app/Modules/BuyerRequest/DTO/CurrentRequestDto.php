<?php

declare(strict_types=1);

namespace App\Modules\BuyerRequest\DTO;

use App\Modules\Invoice\DTO\InvoiceMetaDto;
use App\Modules\Offer\DTO\OfferLinesDto;

/**
 * Полный снимок текущей заявки для публичной страницы.
 */
final readonly class CurrentRequestDto
{
    /**
     * @param  list<TimelineStepDto>  $timeline
     * @param  list<DemoPresetOptionDto>  $availablePresets
     */
    public function __construct(
        public string $demo,
        public string $number,
        public string $processingStatus,
        public string $processingStatusLabel,
        public string $processingStatusDescription,
        public string $paymentStatus,
        public string $paymentStatusLabel,
        public int $processedCount,
        public int $totalCount,
        public string $currency,
        public PayerDto $payer,
        public NextStepDto $nextStep,
        public array $timeline,
        public array $availablePresets,
        public OfferLinesDto $offer,
        public InvoiceMetaDto $invoice,
    ) {}
}
