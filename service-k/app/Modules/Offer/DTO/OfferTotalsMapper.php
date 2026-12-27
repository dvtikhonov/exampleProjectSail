<?php

declare(strict_types=1);

namespace App\Modules\Offer\DTO;

/**
 * Публичный JSON итога по подобранным позициям.
 *
 * Общий маппер для эндпоинта позиций и снимка заявки.
 * Новое поле итога добавляется в одном месте.
 */
final class OfferTotalsMapper
{
    /**
     * @return array{
     *     matchedTotalKopecks: int,
     *     matchedTotalFormatted: string,
     *     processedCount: int,
     *     totalCount: int,
     *     isPreliminary: bool,
     *     note: string
     * }
     */
    public static function toArray(OfferTotalsDto $totals): array
    {
        return [
            'matchedTotalKopecks' => $totals->matchedTotalKopecks,
            'matchedTotalFormatted' => $totals->matchedTotalFormatted,
            'processedCount' => $totals->processedCount,
            'totalCount' => $totals->totalCount,
            'isPreliminary' => $totals->isPreliminary,
            'note' => $totals->note,
        ];
    }
}
