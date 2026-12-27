<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Modules\Offer\Services\OfferLinesService;
use App\Modules\Shared\Enums\DemoPreset;
use App\Modules\Shared\Exceptions\DemoDataException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Support\DemoFixtures;

/**
 * Сборка позиций предложения: pending без цены, неизвестный статус, границы сумм.
 */
final class OfferLinesServiceTest extends TestCase
{
    public function test_lines_maps_matched_item_with_formatted_prices(): void
    {
        $result = $this->service()->lines(DemoFixtures::scenario());
        $line = $result->lines[0];

        $this->assertSame('partial-unpaid', $result->demo);
        $this->assertSame('853933', $result->requestNumber);
        $this->assertCount(2, $result->lines);
        $this->assertSame(1, $line->id);
        $this->assertSame('Труба НПВХ для наружной канализации SN4 Ду110, 3 м', $line->clientName);
        $this->assertSame('Труба ПВХ Sinikon DN110×3,2 SN4, 3000 мм', $line->supplierName);
        $this->assertSame('DEMO-001', $line->supplierSku);
        $this->assertSame(8, $line->quantity);
        $this->assertSame('шт.', $line->unit);
        $this->assertSame(203800, $line->unitPriceKopecks);
        $this->assertSame('2 038,00 ₽', $line->unitPriceFormatted);
        $this->assertSame(1630400, $line->lineTotalKopecks);
        $this->assertSame('16 304,00 ₽', $line->lineTotalFormatted);
        $this->assertSame('2-3 рабочих дня после оплаты', $line->shippingEta);
        $this->assertSame('matched', $line->status);
        $this->assertSame('Подобрано', $line->statusLabel);
        $this->assertSame(1630400, $result->totals->matchedTotalKopecks);
        $this->assertSame('16 304,00 ₽', $result->totals->matchedTotalFormatted);
        $this->assertSame(1, $result->totals->processedCount);
        $this->assertSame(2, $result->totals->totalCount);
        $this->assertTrue($result->totals->isPreliminary);
    }

    public function test_pending_line_has_no_supplier_price_or_eta(): void
    {
        $result = $this->service()->lines(DemoFixtures::scenario());
        $pending = $result->lines[1];

        $this->assertSame(10, $pending->id);
        $this->assertSame('Тройник DN160/110 45°', $pending->clientName);
        $this->assertSame(4, $pending->quantity);
        $this->assertNull($pending->supplierName);
        $this->assertNull($pending->supplierSku);
        $this->assertNull($pending->unitPriceKopecks);
        $this->assertNull($pending->unitPriceFormatted);
        $this->assertNull($pending->lineTotalKopecks);
        $this->assertNull($pending->lineTotalFormatted);
        $this->assertNull($pending->shippingEta);
        $this->assertSame('pending', $pending->status);
        $this->assertSame('Ожидает подбора', $pending->statusLabel);
    }

    public function test_pending_line_hides_prices_even_if_record_contains_them(): void
    {
        $scenario = DemoFixtures::scenario(
            items: [
                DemoFixtures::pendingItem(
                    supplierName: 'Скрытый поставщик',
                    supplierSku: 'HIDDEN',
                    unitPriceKopecks: 100,
                    lineTotalKopecks: 400,
                    shippingEta: 'завтра',
                ),
            ],
            processedCount: 0,
            totalCount: 1,
            totalKopecks: 0,
        );

        $pending = $this->service()->lines($scenario)->lines[0];

        $this->assertNull($pending->supplierName);
        $this->assertNull($pending->supplierSku);
        $this->assertNull($pending->unitPriceKopecks);
        $this->assertNull($pending->lineTotalKopecks);
        $this->assertNull($pending->shippingEta);
    }

    public function test_zero_processed_count_formats_total_as_dash(): void
    {
        $scenario = DemoFixtures::scenario(
            preset: DemoPreset::Matching,
            processingStatus: 'matching',
            processedCount: 0,
            totalCount: 2,
            totalKopecks: 0,
            items: [
                DemoFixtures::pendingItem(id: 1, clientName: 'Позиция 1'),
                DemoFixtures::pendingItem(),
            ],
            totalNote: 'Итог появится позже.',
        );

        $result = $this->service()->lines($scenario);

        $this->assertSame(0, $result->totals->matchedTotalKopecks);
        $this->assertSame('—', $result->totals->matchedTotalFormatted);
        $this->assertSame(0, $result->totals->processedCount);
        $this->assertSame('Итог появится позже.', $result->totals->note);
    }

    public function test_processed_count_one_formats_money_total(): void
    {
        $scenario = DemoFixtures::scenario(
            processedCount: 1,
            totalKopecks: 0,
            items: [DemoFixtures::matchedItem(unitPriceKopecks: 0, lineTotalKopecks: 0, quantity: 1)],
        );

        $result = $this->service()->lines($scenario);

        $this->assertSame('0,00 ₽', $result->totals->matchedTotalFormatted);
        $this->assertSame('0,00 ₽', $result->lines[0]->unitPriceFormatted);
        $this->assertSame('0,00 ₽', $result->lines[0]->lineTotalFormatted);
    }

    public function test_empty_items_returns_empty_lines(): void
    {
        $scenario = DemoFixtures::scenario(
            processedCount: 0,
            totalCount: 0,
            totalKopecks: 0,
            items: [],
        );

        $result = $this->service()->lines($scenario);

        $this->assertSame([], $result->lines);
        $this->assertSame('—', $result->totals->matchedTotalFormatted);
        $this->assertSame(0, $result->totals->totalCount);
    }

    public function test_matched_line_with_null_prices_keeps_null_formatted_values(): void
    {
        $scenario = DemoFixtures::scenario(
            items: [DemoFixtures::matchedItem(unitPriceKopecks: null, lineTotalKopecks: null)],
            processedCount: 1,
            totalCount: 1,
        );

        $line = $this->service()->lines($scenario)->lines[0];

        $this->assertSame('matched', $line->status);
        $this->assertNull($line->unitPriceKopecks);
        $this->assertNull($line->unitPriceFormatted);
        $this->assertNull($line->lineTotalKopecks);
        $this->assertNull($line->lineTotalFormatted);
        $this->assertSame('DEMO-001', $line->supplierSku);
    }

    public function test_quantity_one_and_nonzero_kopecks_are_formatted(): void
    {
        $scenario = DemoFixtures::scenario(
            items: [
                DemoFixtures::matchedItem(
                    quantity: 1,
                    unitPriceKopecks: 203850,
                    lineTotalKopecks: 203850,
                ),
            ],
            processedCount: 1,
            totalCount: 1,
            totalKopecks: 203850,
        );

        $result = $this->service()->lines($scenario);

        $this->assertSame(1, $result->lines[0]->quantity);
        $this->assertSame('2 038,50 ₽', $result->lines[0]->unitPriceFormatted);
        $this->assertSame('2 038,50 ₽', $result->totals->matchedTotalFormatted);
    }

    public function test_large_training_total_is_formatted_from_kopecks(): void
    {
        $scenario = DemoFixtures::scenario(
            processedCount: 9,
            totalCount: 10,
            totalKopecks: 13178600,
        );

        $result = $this->service()->lines($scenario);

        $this->assertSame(13178600, $result->totals->matchedTotalKopecks);
        $this->assertSame('131 786,00 ₽', $result->totals->matchedTotalFormatted);
    }

    public function test_unknown_item_status_throws_demo_data_exception(): void
    {
        $scenario = DemoFixtures::scenario(
            items: [DemoFixtures::matchedItem(id: 7, status: 'cancelled')],
        );

        $this->expectException(DemoDataException::class);
        $this->expectExceptionMessage('Неизвестный статус позиции 7.');

        $this->service()->lines($scenario);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidItemStatusProvider(): array
    {
        return [
            'empty' => [''],
            'uppercase' => ['MATCHED'],
            'unknown' => ['ready'],
            'whitespace' => [' pending'],
        ];
    }

    #[DataProvider('invalidItemStatusProvider')]
    public function test_invalid_item_status_is_rejected(string $status): void
    {
        $scenario = DemoFixtures::scenario(
            items: [DemoFixtures::pendingItem(status: $status)],
        );

        $this->expectException(DemoDataException::class);

        $this->service()->lines($scenario);
    }

    public function test_negative_matched_price_is_rejected(): void
    {
        $scenario = DemoFixtures::scenario(
            items: [DemoFixtures::matchedItem(unitPriceKopecks: -1, lineTotalKopecks: -8)],
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Сумма в копейках не может быть отрицательной.');

        $this->service()->lines($scenario);
    }

    public function test_negative_scenario_total_is_rejected_when_something_is_processed(): void
    {
        $scenario = DemoFixtures::scenario(
            processedCount: 1,
            totalKopecks: -100,
        );

        $this->expectException(InvalidArgumentException::class);

        $this->service()->lines($scenario);
    }

    public function test_negative_total_is_still_rejected_when_nothing_processed(): void
    {
        $scenario = DemoFixtures::scenario(
            processedCount: 0,
            totalKopecks: -1,
            items: [],
        );

        $this->expectException(InvalidArgumentException::class);

        $this->service()->lines($scenario);
    }

    public function test_lines_uses_preset_from_passed_scenario(): void
    {
        $scenario = DemoFixtures::scenario(
            preset: DemoPreset::OfferReadyUnpaid,
            processingStatus: 'offer_ready',
            processedCount: 2,
            totalIsPreliminary: false,
        );

        $result = $this->service()->lines($scenario);

        $this->assertSame('offer-ready-unpaid', $result->demo);
        $this->assertFalse($result->totals->isPreliminary);
    }

    private function service(): OfferLinesService
    {
        return new OfferLinesService;
    }
}
