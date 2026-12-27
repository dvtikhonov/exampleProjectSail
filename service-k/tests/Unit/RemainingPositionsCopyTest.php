<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Shared\DTO\RemainingPositionsCopy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Склонение подписей по числу ещё не подобранных позиций.
 */
final class RemainingPositionsCopyTest extends TestCase
{
    public function test_count_is_difference_of_total_and_processed(): void
    {
        $this->assertSame(1, RemainingPositionsCopy::count(9, 10));
        $this->assertSame(2, RemainingPositionsCopy::count(8, 10));
        $this->assertSame(0, RemainingPositionsCopy::count(10, 10));
        $this->assertSame(0, RemainingPositionsCopy::count(12, 10));
    }

    /**
     * @return array<string, array{int, string, string}>
     */
    public static function untilMatchedProvider(): array
    {
        return [
            'one remaining' => [1, 'пока не подобрана оставшаяся позиция', 'оставшейся позиции'],
            'two remaining' => [2, 'пока не подобраны 2 оставшиеся позиции', '2 оставшихся позиций'],
            'five remaining' => [5, 'пока не подобраны 5 оставшихся позиций', '5 оставшихся позиций'],
            'eleven remaining' => [11, 'пока не подобраны 11 оставшихся позиций', '11 оставшихся позиций'],
            'twenty one remaining' => [21, 'пока не подобрана 21 оставшаяся позиция', '21 оставшейся позиции'],
            'twenty two remaining' => [22, 'пока не подобраны 22 оставшиеся позиции', '22 оставшихся позиций'],
            'zero remaining' => [0, 'пока не подобраны оставшиеся позиции', 'оставшихся позиций'],
        ];
    }

    #[DataProvider('untilMatchedProvider')]
    public function test_declines_remaining_position_phrases(
        int $remaining,
        string $untilMatched,
        string $afterMatching,
    ): void {
        $this->assertSame($untilMatched, RemainingPositionsCopy::untilMatchedClause($remaining));
        $this->assertSame($afterMatching, RemainingPositionsCopy::afterMatchingPhrase($remaining));
        $this->assertSame(
            'Дождаться подбора '.$afterMatching,
            RemainingPositionsCopy::waitMatchingActionLabel($remaining),
        );
        $this->assertSame(
            'Счёт появится после подбора '.$afterMatching.'. Сейчас предложение готово частично.',
            RemainingPositionsCopy::invoiceUnavailableReason($remaining),
        );
    }

    public function test_partial_total_note_uses_remaining_count(): void
    {
        $this->assertSame(
            'Сумма предварительная: подобрано 8 из 10 позиций. После подбора 2 оставшихся позиций итог и счёт могут измениться. Итого сейчас: 100,00 ₽.',
            RemainingPositionsCopy::partialTotalNote(8, 10, '100,00 ₽'),
        );
        $this->assertSame(
            'Сумма предварительная: подобрано 9 из 10 позиций. После подбора оставшейся позиции итог и счёт могут измениться. Итого сейчас: 131 786,00 ₽.',
            RemainingPositionsCopy::partialTotalNote(9, 10, '131 786,00 ₽'),
        );
    }
}
