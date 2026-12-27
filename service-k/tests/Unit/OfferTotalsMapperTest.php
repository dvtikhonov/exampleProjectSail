<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Offer\DTO\OfferTotalsDto;
use App\Modules\Offer\DTO\OfferTotalsMapper;
use PHPUnit\Framework\TestCase;

/**
 * Публичный JSON итога: предварительная сумма и закрытый итог.
 */
final class OfferTotalsMapperTest extends TestCase
{
    public function test_maps_preliminary_totals(): void
    {
        $payload = OfferTotalsMapper::toArray($this->preliminaryTotals());

        $this->assertSame([
            'matchedTotalKopecks' => 13178600,
            'matchedTotalFormatted' => '131 786,00 ₽',
            'processedCount' => 9,
            'totalCount' => 10,
            'isPreliminary' => true,
            'note' => 'Итог предварительный: одна позиция ещё не подобрана.',
        ], $payload);
    }

    public function test_maps_final_totals(): void
    {
        $payload = OfferTotalsMapper::toArray($this->finalTotals());

        $this->assertSame(13928600, $payload['matchedTotalKopecks']);
        $this->assertSame('139 286,00 ₽', $payload['matchedTotalFormatted']);
        $this->assertSame(10, $payload['processedCount']);
        $this->assertSame(10, $payload['totalCount']);
        $this->assertFalse($payload['isPreliminary']);
        $this->assertSame('Итог по всем подобранным позициям.', $payload['note']);
    }

    public function test_maps_empty_totals_without_price(): void
    {
        $payload = OfferTotalsMapper::toArray($this->emptyTotals());

        $this->assertSame(0, $payload['matchedTotalKopecks']);
        $this->assertSame('—', $payload['matchedTotalFormatted']);
        $this->assertSame(0, $payload['processedCount']);
        $this->assertSame(0, $payload['totalCount']);
        $this->assertTrue($payload['isPreliminary']);
        $this->assertSame('Итог появится позже.', $payload['note']);
    }

    private function preliminaryTotals(): OfferTotalsDto
    {
        return new OfferTotalsDto(
            matchedTotalKopecks: 13178600,
            matchedTotalFormatted: '131 786,00 ₽',
            processedCount: 9,
            totalCount: 10,
            isPreliminary: true,
            note: 'Итог предварительный: одна позиция ещё не подобрана.',
        );
    }

    private function finalTotals(): OfferTotalsDto
    {
        return new OfferTotalsDto(
            matchedTotalKopecks: 13928600,
            matchedTotalFormatted: '139 286,00 ₽',
            processedCount: 10,
            totalCount: 10,
            isPreliminary: false,
            note: 'Итог по всем подобранным позициям.',
        );
    }

    private function emptyTotals(): OfferTotalsDto
    {
        return new OfferTotalsDto(
            matchedTotalKopecks: 0,
            matchedTotalFormatted: '—',
            processedCount: 0,
            totalCount: 0,
            isPreliminary: true,
            note: 'Итог появится позже.',
        );
    }
}
