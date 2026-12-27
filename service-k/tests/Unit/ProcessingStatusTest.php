<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\BuyerRequest\Enums\ProcessingStatus;
use PHPUnit\Framework\TestCase;

/**
 * Подпись статуса обработки для покупателя.
 */
final class ProcessingStatusTest extends TestCase
{
    public function test_partial_offer_label_includes_percent_of_total_positions(): void
    {
        $label = ProcessingStatus::OfferPartial->labelForBuyer(9, 10);

        $this->assertSame('Предложение частично готово (90%)', $label);
    }

    public function test_other_statuses_keep_plain_label(): void
    {
        $label = ProcessingStatus::OfferReady->labelForBuyer(10, 10);

        $this->assertSame('Предложение готово', $label);
    }
}
