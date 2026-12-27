<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Shared\DTO\DemoAmountLimits;
use App\Modules\Shared\Exceptions\DemoDataException;
use PHPUnit\Framework\TestCase;

/**
 * Границы количества и копеек: произведение должно оставаться целым.
 */
final class DemoAmountLimitsTest extends TestCase
{
    public function test_training_line_total_is_product_of_price_and_quantity(): void
    {
        $this->assertSame(1630400, DemoAmountLimits::lineTotalKopecks(203800, 8));
        $this->assertSame(0, DemoAmountLimits::lineTotalKopecks(187500, 0));
        $this->assertSame(0, DemoAmountLimits::lineTotalKopecks(0, 8));
    }

    public function test_product_at_int_boundary_is_accepted(): void
    {
        $quantity = intdiv(PHP_INT_MAX, 187500);

        $this->assertSame(187500 * $quantity, DemoAmountLimits::lineTotalKopecks(187500, $quantity));
    }

    public function test_product_overflow_is_rejected_as_demo_data(): void
    {
        $quantity = intdiv(PHP_INT_MAX, 187500) + 1;

        $this->expectException(DemoDataException::class);
        $this->expectExceptionMessage('В order.json произведение цены и количества не помещается в целое число.');

        DemoAmountLimits::lineTotalKopecks(187500, $quantity);
    }

    public function test_quantity_above_maximum_is_rejected(): void
    {
        $this->expectException(DemoDataException::class);
        $this->expectExceptionMessage('В order.json поле items.0.quantity превышает допустимый максимум.');

        DemoAmountLimits::assertQuantity(DemoAmountLimits::MAX_QUANTITY + 1, 'items.0.quantity');
    }

    public function test_kopecks_above_maximum_are_rejected(): void
    {
        $this->expectException(DemoDataException::class);
        $this->expectExceptionMessage('В order.json поле totalKopecks превышает допустимый максимум.');

        DemoAmountLimits::assertKopecks(DemoAmountLimits::MAX_KOPECKS + 1, 'totalKopecks');
    }
}
