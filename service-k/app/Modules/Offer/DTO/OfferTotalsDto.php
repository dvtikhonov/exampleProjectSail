<?php

declare(strict_types=1);

namespace App\Modules\Offer\DTO;

/**
 * Итог только по оценённым (подобранным) позициям.
 */
final readonly class OfferTotalsDto
{
    public function __construct(
        public int $matchedTotalKopecks,
        public string $matchedTotalFormatted,
        public int $processedCount,
        public int $totalCount,
        public bool $isPreliminary,
        public string $note,
    ) {}
}
