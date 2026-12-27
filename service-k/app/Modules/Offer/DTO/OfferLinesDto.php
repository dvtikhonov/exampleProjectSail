<?php

declare(strict_types=1);

namespace App\Modules\Offer\DTO;

/**
 * Позиции заявки и итог по подобранным строкам.
 */
final readonly class OfferLinesDto
{
    /**
     * @param  list<OfferLineDto>  $lines
     */
    public function __construct(
        public string $demo,
        public string $requestNumber,
        public array $lines,
        public OfferTotalsDto $totals,
    ) {}
}
