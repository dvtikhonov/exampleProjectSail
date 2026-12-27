<?php

declare(strict_types=1);

namespace App\Modules\BuyerRequest\DTO;

/**
 * Что происходит сейчас и нужно ли действие покупателя.
 */
final readonly class NextStepDto
{
    /**
     * @param  list<BuyerActionDto>  $buyerActions
     */
    public function __construct(
        public string $summary,
        public bool $buyerActionRequired,
        public array $buyerActions,
    ) {}
}
