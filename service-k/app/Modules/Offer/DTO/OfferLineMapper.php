<?php

declare(strict_types=1);

namespace App\Modules\Offer\DTO;

/**
 * Публичный JSON одной строки предложения.
 *
 * Общий маппер для эндпоинта позиций и снимка заявки.
 * Новое поле линии добавляется в одном месте.
 */
final class OfferLineMapper
{
    /**
     * @return array{
     *     id: int,
     *     clientName: string,
     *     supplierName: ?string,
     *     supplierSku: ?string,
     *     quantity: int,
     *     unit: string,
     *     unitPriceKopecks: ?int,
     *     unitPriceFormatted: ?string,
     *     lineTotalKopecks: ?int,
     *     lineTotalFormatted: ?string,
     *     shippingEta: ?string,
     *     status: string,
     *     statusLabel: string
     * }
     */
    public static function toArray(OfferLineDto $line): array
    {
        return [
            'id' => $line->id,
            'clientName' => $line->clientName,
            'supplierName' => $line->supplierName,
            'supplierSku' => $line->supplierSku,
            'quantity' => $line->quantity,
            'unit' => $line->unit,
            'unitPriceKopecks' => $line->unitPriceKopecks,
            'unitPriceFormatted' => $line->unitPriceFormatted,
            'lineTotalKopecks' => $line->lineTotalKopecks,
            'lineTotalFormatted' => $line->lineTotalFormatted,
            'shippingEta' => $line->shippingEta,
            'status' => $line->status,
            'statusLabel' => $line->statusLabel,
        ];
    }

    /**
     * @param  list<OfferLineDto>  $lines
     * @return list<array<string, mixed>>
     */
    public static function collection(array $lines): array
    {
        return array_map(self::toArray(...), $lines);
    }
}
