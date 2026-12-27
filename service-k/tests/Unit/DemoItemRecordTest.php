<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Shared\Exceptions\DemoDataException;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Support\DemoFixtures;

/**
 * Демо-надстройка позиции не должна переполнять сумму строки.
 */
final class DemoItemRecordTest extends TestCase
{
    public function test_as_matched_sets_line_total_from_price_and_quantity(): void
    {
        $matched = DemoFixtures::pendingItem(quantity: 4)->asMatched(
            'Тройник ПВХ',
            'DEMO-010',
            187500,
            '5-7 рабочих дней после оплаты',
        );

        $this->assertSame(187500, $matched->unitPriceKopecks);
        $this->assertSame(750000, $matched->lineTotalKopecks);
        $this->assertTrue($matched->isMatched());
    }

    public function test_as_matched_overflow_is_rejected_as_demo_data(): void
    {
        $item = DemoFixtures::pendingItem(quantity: intdiv(PHP_INT_MAX, 187500) + 1);

        $this->expectException(DemoDataException::class);
        $this->expectExceptionMessage('В order.json произведение цены и количества не помещается в целое число.');

        $item->asMatched(
            'Тройник ПВХ',
            'DEMO-010',
            187500,
            '5-7 рабочих дней после оплаты',
        );
    }
}
