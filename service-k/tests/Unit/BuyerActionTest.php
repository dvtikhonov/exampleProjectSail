<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\BuyerRequest\Enums\BuyerAction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Готовые подписи действий покупателя.
 */
final class BuyerActionTest extends TestCase
{
    public function test_static_labels_do_not_depend_on_remaining_count(): void
    {
        $this->assertSame('Скачать счёт', BuyerAction::DownloadInvoice->label());
        $this->assertSame('Оплатить по счёту', BuyerAction::PayInvoice->label(5));
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function waitMatchingLabelProvider(): array
    {
        return [
            'one' => [1, 'Дождаться подбора оставшейся позиции'],
            'two' => [2, 'Дождаться подбора 2 оставшихся позиций'],
            'five' => [5, 'Дождаться подбора 5 оставшихся позиций'],
            'twenty one' => [21, 'Дождаться подбора 21 оставшейся позиции'],
        ];
    }

    #[DataProvider('waitMatchingLabelProvider')]
    public function test_wait_matching_label_uses_remaining_positions_copy(int $remaining, string $expected): void
    {
        $this->assertSame($expected, BuyerAction::WaitMatching->label($remaining));
    }
}
