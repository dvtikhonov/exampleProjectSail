<?php

declare(strict_types=1);

namespace App\Modules\Offer\Services;

use App\Modules\Offer\Contracts\OfferLinesQueryInterface;
use App\Modules\Offer\DTO\OfferLineDto;
use App\Modules\Offer\DTO\OfferLinesDto;
use App\Modules\Offer\DTO\OfferTotalsDto;
use App\Modules\Offer\Enums\OfferLineStatus;
use App\Modules\Shared\DTO\DemoItemRecord;
use App\Modules\Shared\DTO\DemoScenario;
use App\Modules\Shared\DTO\Money;
use App\Modules\Shared\Enums\Currency;
use App\Modules\Shared\Exceptions\DemoDataException;

/**
 * Собирает позиции предложения из демо-сценария. Pending без цены.
 */
final class OfferLinesService implements OfferLinesQueryInterface
{
    /**
     * {@inheritdoc}
     */
    public function lines(DemoScenario $scenario): OfferLinesDto
    {
        $lines = [];

        foreach ($scenario->items as $item) {
            $lines[] = $this->mapLine($item, $scenario->currency);
        }

        $total = new Money($scenario->totalKopecks, $scenario->currency);
        $formattedTotal = $scenario->processedCount === 0 ? '—' : $total->format();

        return new OfferLinesDto(
            demo: $scenario->preset->value,
            requestNumber: $scenario->number,
            lines: $lines,
            totals: new OfferTotalsDto(
                matchedTotalKopecks: $scenario->totalKopecks,
                matchedTotalFormatted: $formattedTotal,
                processedCount: $scenario->processedCount,
                totalCount: $scenario->totalCount,
                isPreliminary: $scenario->totalIsPreliminary,
                note: $scenario->totalNote,
            ),
        );
    }

    private function mapLine(DemoItemRecord $item, Currency $currency): OfferLineDto
    {
        $status = OfferLineStatus::tryFrom($item->status);
        if ($status === null) {
            throw new DemoDataException('Неизвестный статус позиции '.$item->id.'.');
        }

        $unitPrice = $status === OfferLineStatus::Pending
            ? null
            : Money::fromNullableKopecks($item->unitPriceKopecks, $currency);
        $lineTotal = $status === OfferLineStatus::Pending
            ? null
            : Money::fromNullableKopecks($item->lineTotalKopecks, $currency);

        return new OfferLineDto(
            id: $item->id,
            clientName: $item->clientName,
            supplierName: $status === OfferLineStatus::Pending ? null : $item->supplierName,
            supplierSku: $status === OfferLineStatus::Pending ? null : $item->supplierSku,
            quantity: $item->quantity,
            unit: $item->unit,
            unitPriceKopecks: $unitPrice?->kopecks,
            unitPriceFormatted: $unitPrice?->format(),
            lineTotalKopecks: $lineTotal?->kopecks,
            lineTotalFormatted: $lineTotal?->format(),
            shippingEta: $status === OfferLineStatus::Pending ? null : $item->shippingEta,
            status: $status->value,
            statusLabel: $status->label(),
        );
    }
}
