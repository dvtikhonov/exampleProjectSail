<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Shared\DTO\Money;
use PHPUnit\Framework\TestCase;

/**
 * Форматирование учебных сумм из копеек.
 */
final class MoneyTest extends TestCase
{
    public function test_formats_training_total_from_kopecks(): void
    {
        $money = new Money(13178600);

        $this->assertSame('131 786,00 ₽', $money->format());
    }

    public function test_formats_amount_with_nonzero_kopecks(): void
    {
        $money = new Money(203850);

        $this->assertSame('2 038,50 ₽', $money->format());
    }

    public function test_formats_zero_with_kopecks(): void
    {
        $money = new Money(0);

        $this->assertSame('0,00 ₽', $money->format());
    }
}
