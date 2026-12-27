<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Modules\Shared\Contracts\DemoOrderRepositoryInterface;
use App\Modules\Shared\DTO\DemoAmountLimits;
use App\Modules\Shared\DTO\DemoItemRecord;
use App\Modules\Shared\DTO\DemoOrderRecord;
use App\Modules\Shared\Enums\DemoPreset;
use App\Modules\Shared\Exceptions\DemoDataException;
use App\Modules\Shared\Services\DemoScenarioResolver;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Support\DemoFixtures;

/**
 * Накладывание демо-пресетов на учебную заявку.
 */
final class DemoScenarioResolverTest extends TestCase
{
    public function test_partial_unpaid_keeps_order_snapshot_and_marks_total_preliminary(): void
    {
        $order = DemoFixtures::trainingOrder();
        $scenario = $this->resolver($order)->resolve(DemoPreset::PartialUnpaid);

        $this->assertSame(DemoPreset::PartialUnpaid, $scenario->preset);
        $this->assertSame('853933', $scenario->number);
        $this->assertSame('offer_partial', $scenario->processingStatus);
        $this->assertSame('unpaid', $scenario->paymentStatus);
        $this->assertSame(9, $scenario->processedCount);
        $this->assertSame(10, $scenario->totalCount);
        $this->assertSame(13178600, $scenario->totalKopecks);
        $this->assertFalse($scenario->invoiceAvailable);
        $this->assertSame(
            'Счёт появится после подбора оставшейся позиции. Сейчас предложение готово частично.',
            $scenario->invoiceUnavailableReason,
        );
        $this->assertTrue($scenario->totalIsPreliminary);
        $this->assertSame($order->items, $scenario->items);
        $this->assertSame('pending', $scenario->items[9]->status);
        $this->assertNull($scenario->items[9]->unitPriceKopecks);
        $this->assertStringContainsString('9 из 10', $scenario->totalNote);
        $this->assertStringContainsString('оставшейся позиции', $scenario->totalNote);
        $this->assertStringContainsString('131 786,00 ₽', $scenario->totalNote);
    }

    public function test_partial_unpaid_declines_copy_when_two_positions_remain(): void
    {
        $order = DemoFixtures::order(
            processedCount: 1,
            totalCount: 3,
            items: [
                DemoFixtures::matchedItem(),
                DemoFixtures::pendingItem(),
                DemoFixtures::pendingItem(id: 11, clientName: 'Другая позиция', quantity: 1),
            ],
        );
        $scenario = $this->resolver($order)->resolve(DemoPreset::PartialUnpaid);

        $this->assertSame(1, $scenario->processedCount);
        $this->assertSame(3, $scenario->totalCount);
        $this->assertSame(
            'Счёт появится после подбора 2 оставшихся позиций. Сейчас предложение готово частично.',
            $scenario->invoiceUnavailableReason,
        );
        $this->assertStringContainsString('После подбора 2 оставшихся позиций', $scenario->totalNote);
        $this->assertStringNotContainsString('оставшейся позиции', $scenario->totalNote);
    }

    public function test_matching_hides_supplier_offers_and_invoice(): void
    {
        $scenario = $this->resolver(DemoFixtures::trainingOrder())->resolve(DemoPreset::Matching);

        $this->assertSame(DemoPreset::Matching, $scenario->preset);
        $this->assertSame('matching', $scenario->processingStatus);
        $this->assertSame('unpaid', $scenario->paymentStatus);
        $this->assertSame(0, $scenario->processedCount);
        $this->assertSame(10, $scenario->totalCount);
        $this->assertSame(0, $scenario->totalKopecks);
        $this->assertFalse($scenario->invoiceAvailable);
        $this->assertSame(
            'Счёт появится после подбора товаров. Сейчас компания ещё готовит предложение.',
            $scenario->invoiceUnavailableReason,
        );
        $this->assertTrue($scenario->totalIsPreliminary);
        $this->assertCount(10, $scenario->items);

        foreach ($scenario->items as $item) {
            $this->assertSame('pending', $item->status);
            $this->assertNull($item->supplierName);
            $this->assertNull($item->supplierSku);
            $this->assertNull($item->unitPriceKopecks);
            $this->assertNull($item->lineTotalKopecks);
            $this->assertNull($item->shippingEta);
        }
    }

    public function test_offer_ready_unpaid_completes_pending_item_and_opens_invoice(): void
    {
        $scenario = $this->resolver(DemoFixtures::trainingOrder())->resolve(DemoPreset::OfferReadyUnpaid);
        $completed = $scenario->items[9];

        $this->assertSame(DemoPreset::OfferReadyUnpaid, $scenario->preset);
        $this->assertSame('offer_ready', $scenario->processingStatus);
        $this->assertSame('unpaid', $scenario->paymentStatus);
        $this->assertSame(10, $scenario->processedCount);
        $this->assertSame(10, $scenario->totalCount);
        $this->assertSame(13928600, $scenario->totalKopecks);
        $this->assertTrue($scenario->invoiceAvailable);
        $this->assertNull($scenario->invoiceUnavailableReason);
        $this->assertFalse($scenario->totalIsPreliminary);
        $this->assertSame('matched', $completed->status);
        $this->assertSame('Тройник ПВХ для наружной канализации DN160/110, 45°', $completed->supplierName);
        $this->assertSame('DEMO-010', $completed->supplierSku);
        $this->assertSame(187500, $completed->unitPriceKopecks);
        $this->assertSame(750000, $completed->lineTotalKopecks);
        $this->assertSame('5-7 рабочих дней после оплаты', $completed->shippingEta);
        $this->assertStringContainsString('139 286,00 ₽', $scenario->totalNote);
    }

    public function test_paid_fulfilling_keeps_full_offer_and_separates_payment(): void
    {
        $scenario = $this->resolver(DemoFixtures::trainingOrder())->resolve(DemoPreset::PaidFulfilling);

        $this->assertSame(DemoPreset::PaidFulfilling, $scenario->preset);
        $this->assertSame('fulfilling', $scenario->processingStatus);
        $this->assertSame('paid', $scenario->paymentStatus);
        $this->assertSame(10, $scenario->processedCount);
        $this->assertSame(13928600, $scenario->totalKopecks);
        $this->assertFalse($scenario->invoiceAvailable);
        $this->assertSame(
            'Заявка уже оплачена, скачивать счёт не нужно. Компания готовит отгрузку.',
            $scenario->invoiceUnavailableReason,
        );
        $this->assertFalse($scenario->totalIsPreliminary);
        $this->assertSame('matched', $scenario->items[9]->status);
        $this->assertSame('DEMO-010', $scenario->items[9]->supplierSku);
        $this->assertStringContainsString('139 286,00 ₽', $scenario->totalNote);
    }

    /**
     * @return array<string, array{DemoPreset, string, string}>
     */
    public static function presetStatusProvider(): array
    {
        return [
            'partial unpaid' => [DemoPreset::PartialUnpaid, 'offer_partial', 'unpaid'],
            'matching' => [DemoPreset::Matching, 'matching', 'unpaid'],
            'offer ready unpaid' => [DemoPreset::OfferReadyUnpaid, 'offer_ready', 'unpaid'],
            'paid fulfilling' => [DemoPreset::PaidFulfilling, 'fulfilling', 'paid'],
        ];
    }

    #[DataProvider('presetStatusProvider')]
    public function test_each_preset_sets_processing_and_payment_independently(
        DemoPreset $preset,
        string $processingStatus,
        string $paymentStatus,
    ): void {
        $scenario = $this->resolver(DemoFixtures::order())->resolve($preset);

        $this->assertSame($preset, $scenario->preset);
        $this->assertSame($processingStatus, $scenario->processingStatus);
        $this->assertSame($paymentStatus, $scenario->paymentStatus);
        $this->assertSame('853933', $scenario->number);
        $this->assertSame('ООО Учебный покупатель', $scenario->payer->name);
        $this->assertSame('DEMO-853933', $scenario->invoice->number);
    }

    /**
     * @return array<string, array{DemoPreset, string}>
     */
    public static function presetIgnoresOrderPaymentProvider(): array
    {
        return [
            'partial unpaid' => [DemoPreset::PartialUnpaid, 'unpaid'],
            'matching' => [DemoPreset::Matching, 'unpaid'],
            'offer ready unpaid' => [DemoPreset::OfferReadyUnpaid, 'unpaid'],
            'paid fulfilling' => [DemoPreset::PaidFulfilling, 'paid'],
        ];
    }

    #[DataProvider('presetIgnoresOrderPaymentProvider')]
    public function test_preset_payment_does_not_follow_order_json(
        DemoPreset $preset,
        string $expectedPaymentStatus,
    ): void {
        $order = DemoFixtures::order(paymentStatus: 'paid');
        $scenario = $this->resolver($order)->resolve($preset);

        $this->assertSame('paid', $order->paymentStatus);
        $this->assertSame($expectedPaymentStatus, $scenario->paymentStatus);
    }

    public function test_offer_ready_does_not_overwrite_already_matched_item_ten(): void
    {
        $alreadyMatched = DemoFixtures::matchedItem(
            id: 10,
            clientName: 'Тройник DN160/110 45°',
            supplierName: 'Уже подобранный поставщик',
            supplierSku: 'KEEP-010',
            quantity: 4,
            unitPriceKopecks: 10000,
            lineTotalKopecks: 40000,
        );
        $order = DemoFixtures::order(
            processedCount: 2,
            totalCount: 2,
            totalKopecks: 1670400,
            items: [DemoFixtures::matchedItem(), $alreadyMatched],
        );

        $scenario = $this->resolver($order)->resolve(DemoPreset::OfferReadyUnpaid);

        $this->assertSame('KEEP-010', $scenario->items[1]->supplierSku);
        $this->assertSame('Уже подобранный поставщик', $scenario->items[1]->supplierName);
        $this->assertSame(1670400, $scenario->totalKopecks);
    }

    public function test_offer_ready_completes_every_pending_item_regardless_of_id(): void
    {
        $otherPending = DemoFixtures::pendingItem(id: 11, clientName: 'Другая позиция', quantity: 1);
        $order = DemoFixtures::order(
            processedCount: 1,
            totalCount: 3,
            items: [DemoFixtures::matchedItem(), DemoFixtures::pendingItem(), $otherPending],
        );

        $scenario = $this->resolver($order)->resolve(DemoPreset::OfferReadyUnpaid);

        $this->assertSame('matched', $scenario->items[1]->status);
        $this->assertSame('DEMO-010', $scenario->items[1]->supplierSku);
        $this->assertSame('matched', $scenario->items[2]->status);
        $this->assertSame('Другая позиция', $scenario->items[2]->supplierName);
        $this->assertSame('DEMO-011', $scenario->items[2]->supplierSku);
        $this->assertSame(187500, $scenario->items[2]->unitPriceKopecks);
        $this->assertSame(187500, $scenario->items[2]->lineTotalKopecks);
        $this->assertSame(3, $scenario->processedCount);
        $this->assertSame(1630400 + 750000 + 187500, $scenario->totalKopecks);
        $this->assertTrue($scenario->invoiceAvailable);
        $this->assertFalse($scenario->totalIsPreliminary);
    }

    public function test_offer_ready_completes_pending_item_that_is_not_tenth(): void
    {
        $order = DemoFixtures::order(
            processedCount: 1,
            totalCount: 2,
            items: [
                DemoFixtures::matchedItem(),
                DemoFixtures::pendingItem(id: 7, clientName: 'Муфта DN110', quantity: 2),
            ],
        );

        $scenario = $this->resolver($order)->resolve(DemoPreset::OfferReadyUnpaid);
        $completed = $scenario->items[1];

        $this->assertSame('matched', $completed->status);
        $this->assertSame('Муфта DN110', $completed->supplierName);
        $this->assertSame('DEMO-007', $completed->supplierSku);
        $this->assertSame(187500, $completed->unitPriceKopecks);
        $this->assertSame(375000, $completed->lineTotalKopecks);
        $this->assertSame(2, $scenario->processedCount);
        $this->assertSame(1630400 + 375000, $scenario->totalKopecks);
        $this->assertTrue($scenario->invoiceAvailable);
        $this->assertFalse($scenario->totalIsPreliminary);
    }

    public function test_paid_fulfilling_completes_pending_item_that_is_not_tenth(): void
    {
        $order = DemoFixtures::order(
            processedCount: 0,
            totalCount: 1,
            totalKopecks: 0,
            items: [DemoFixtures::pendingItem(id: 3, clientName: 'Отвод DN110 45°', quantity: 1)],
        );

        $scenario = $this->resolver($order)->resolve(DemoPreset::PaidFulfilling);

        $this->assertSame('matched', $scenario->items[0]->status);
        $this->assertSame('DEMO-003', $scenario->items[0]->supplierSku);
        $this->assertSame(1, $scenario->processedCount);
        $this->assertSame(187500, $scenario->totalKopecks);
        $this->assertFalse($scenario->invoiceAvailable);
        $this->assertFalse($scenario->totalIsPreliminary);
    }

    public function test_offer_ready_with_empty_items_returns_zero_total(): void
    {
        $order = DemoFixtures::order(
            processedCount: 0,
            totalCount: 0,
            totalKopecks: 0,
            items: [],
        );

        $scenario = $this->resolver($order)->resolve(DemoPreset::OfferReadyUnpaid);

        $this->assertSame([], $scenario->items);
        $this->assertSame(0, $scenario->processedCount);
        $this->assertSame(0, $scenario->totalCount);
        $this->assertSame(0, $scenario->totalKopecks);
        $this->assertTrue($scenario->invoiceAvailable);
    }

    public function test_matching_with_empty_items_keeps_zero_counts(): void
    {
        $order = DemoFixtures::order(
            processedCount: 0,
            totalCount: 0,
            totalKopecks: 0,
            items: [],
        );

        $scenario = $this->resolver($order)->resolve(DemoPreset::Matching);

        $this->assertSame([], $scenario->items);
        $this->assertSame(0, $scenario->processedCount);
        $this->assertSame(0, $scenario->totalKopecks);
    }

    public function test_partial_unpaid_with_all_matched_items_opens_ready_offer(): void
    {
        $matchedPending = DemoFixtures::matchedItem(
            id: 10,
            clientName: 'Тройник DN160/110 45°',
            supplierName: 'Тройник ПВХ для наружной канализации DN160/110, 45°',
            supplierSku: 'DEMO-010',
            quantity: 4,
            unitPriceKopecks: 187500,
            lineTotalKopecks: 750000,
            shippingEta: '5-7 рабочих дней после оплаты',
        );
        $order = DemoFixtures::order(
            processedCount: 10,
            totalCount: 10,
            totalKopecks: 13928600,
            items: [
                ...array_slice(DemoFixtures::trainingOrder()->items, 0, 9),
                $matchedPending,
            ],
        );

        $scenario = $this->resolver($order)->resolve(DemoPreset::PartialUnpaid);

        $this->assertSame(DemoPreset::PartialUnpaid, $scenario->preset);
        $this->assertSame('offer_ready', $scenario->processingStatus);
        $this->assertSame('unpaid', $scenario->paymentStatus);
        $this->assertSame(10, $scenario->processedCount);
        $this->assertSame(10, $scenario->totalCount);
        $this->assertSame(13928600, $scenario->totalKopecks);
        $this->assertTrue($scenario->invoiceAvailable);
        $this->assertNull($scenario->invoiceUnavailableReason);
        $this->assertFalse($scenario->totalIsPreliminary);
        $this->assertSame($order->items, $scenario->items);
        $this->assertSame('matched', $scenario->items[9]->status);
        $this->assertSame('DEMO-010', $scenario->items[9]->supplierSku);
        $this->assertStringContainsString('139 286,00 ₽', $scenario->totalNote);
        $this->assertStringNotContainsString('предварительная', $scenario->totalNote);
    }

    public function test_partial_unpaid_with_no_matched_items_shows_matching(): void
    {
        $order = DemoFixtures::order(
            processedCount: 0,
            totalCount: 2,
            totalKopecks: 0,
            items: [
                DemoFixtures::pendingItem(id: 1, clientName: 'Труба', quantity: 8),
                DemoFixtures::pendingItem(),
            ],
        );

        $scenario = $this->resolver($order)->resolve(DemoPreset::PartialUnpaid);

        $this->assertSame(DemoPreset::PartialUnpaid, $scenario->preset);
        $this->assertSame('matching', $scenario->processingStatus);
        $this->assertSame('unpaid', $scenario->paymentStatus);
        $this->assertSame(0, $scenario->processedCount);
        $this->assertSame(2, $scenario->totalCount);
        $this->assertSame(0, $scenario->totalKopecks);
        $this->assertFalse($scenario->invoiceAvailable);
        $this->assertSame(
            'Счёт появится после подбора товаров. Сейчас компания ещё готовит предложение.',
            $scenario->invoiceUnavailableReason,
        );
        $this->assertTrue($scenario->totalIsPreliminary);
        $this->assertSame('pending', $scenario->items[0]->status);
        $this->assertStringContainsString('подбор предложений поставщиков', $scenario->totalNote);
    }

    public function test_partial_unpaid_with_zero_total_shows_matching_until_first_offer(): void
    {
        $order = DemoFixtures::order(
            processedCount: 0,
            totalCount: 0,
            totalKopecks: 0,
            items: [],
        );

        $scenario = $this->resolver($order)->resolve(DemoPreset::PartialUnpaid);

        $this->assertSame('matching', $scenario->processingStatus);
        $this->assertSame(0, $scenario->processedCount);
        $this->assertSame(0, $scenario->totalCount);
        $this->assertSame(0, $scenario->totalKopecks);
        $this->assertFalse($scenario->invoiceAvailable);
        $this->assertSame(
            'Счёт появится после подбора товаров. Сейчас компания ещё готовит предложение.',
            $scenario->invoiceUnavailableReason,
        );
        $this->assertStringContainsString('подбор предложений поставщиков', $scenario->totalNote);
    }

    public function test_offer_ready_completes_item_ten_with_quantity_one(): void
    {
        $order = DemoFixtures::order(
            items: [
                DemoFixtures::matchedItem(lineTotalKopecks: 100, unitPriceKopecks: 100, quantity: 1),
                DemoFixtures::pendingItem(quantity: 1),
            ],
            totalKopecks: 100,
        );

        $scenario = $this->resolver($order)->resolve(DemoPreset::OfferReadyUnpaid);

        $this->assertSame(187500, $scenario->items[1]->lineTotalKopecks);
        $this->assertSame(187600, $scenario->totalKopecks);
    }

    public function test_offer_ready_rejects_quantity_that_overflows_demo_price(): void
    {
        $order = DemoFixtures::order(
            items: [
                DemoFixtures::matchedItem(),
                DemoFixtures::pendingItem(quantity: intdiv(PHP_INT_MAX, 187500) + 1),
            ],
        );

        $this->expectException(DemoDataException::class);
        $this->expectExceptionMessage('В order.json произведение цены и количества не помещается в целое число.');

        $this->resolver($order)->resolve(DemoPreset::OfferReadyUnpaid);
    }

    public function test_offer_ready_rejects_overlay_total_above_maximum(): void
    {
        $this->expectException(DemoDataException::class);
        $this->expectExceptionMessage('В order.json поле totalKopecks превышает допустимый максимум.');

        $this->resolver($this->pendingOrderAboveOverlayCeiling())->resolve(DemoPreset::OfferReadyUnpaid);
    }

    public function test_paid_fulfilling_rejects_overlay_total_above_maximum(): void
    {
        $this->expectException(DemoDataException::class);
        $this->expectExceptionMessage('В order.json поле totalKopecks превышает допустимый максимум.');

        $this->resolver($this->pendingOrderAboveOverlayCeiling())->resolve(DemoPreset::PaidFulfilling);
    }

    public function test_offer_ready_accepts_overlay_total_at_maximum(): void
    {
        $overlayLine = 187500 * DemoAmountLimits::MAX_QUANTITY;
        $matchedTotal = DemoAmountLimits::MAX_KOPECKS - $overlayLine;
        $order = DemoFixtures::order(
            processedCount: 1,
            totalCount: 2,
            totalKopecks: $matchedTotal,
            items: [
                DemoFixtures::matchedItem(
                    quantity: 1,
                    unitPriceKopecks: $matchedTotal,
                    lineTotalKopecks: $matchedTotal,
                ),
                DemoFixtures::pendingItem(quantity: DemoAmountLimits::MAX_QUANTITY),
            ],
        );

        $scenario = $this->resolver($order)->resolve(DemoPreset::OfferReadyUnpaid);

        $this->assertSame(DemoAmountLimits::MAX_KOPECKS, $scenario->totalKopecks);
        $this->assertSame($overlayLine, $scenario->items[1]->lineTotalKopecks);
    }

    public function test_partial_unpaid_keeps_pending_file_total_when_overlay_would_exceed_maximum(): void
    {
        $scenario = $this->resolver($this->pendingOrderAboveOverlayCeiling())
            ->resolve(DemoPreset::PartialUnpaid);

        $this->assertSame(0, $scenario->totalKopecks);
        $this->assertSame('matching', $scenario->processingStatus);
    }

    public function test_offer_ready_completes_item_ten_with_quantity_zero(): void
    {
        $order = DemoFixtures::order(
            items: [
                DemoFixtures::matchedItem(),
                DemoFixtures::pendingItem(quantity: 0),
            ],
        );

        $scenario = $this->resolver($order)->resolve(DemoPreset::OfferReadyUnpaid);

        $this->assertSame(0, $scenario->items[1]->quantity);
        $this->assertSame(0, $scenario->items[1]->lineTotalKopecks);
        $this->assertSame(1630400, $scenario->totalKopecks);
    }

    public function test_offer_ready_skips_matched_item_without_line_total(): void
    {
        $matchedWithoutTotal = DemoFixtures::matchedItem(
            id: 2,
            lineTotalKopecks: null,
            unitPriceKopecks: null,
        );
        $order = DemoFixtures::order(
            items: [$matchedWithoutTotal, DemoFixtures::pendingItem()],
        );

        $scenario = $this->resolver($order)->resolve(DemoPreset::OfferReadyUnpaid);

        $this->assertSame(750000, $scenario->totalKopecks);
    }

    public function test_partial_unpaid_rejects_negative_total(): void
    {
        $order = DemoFixtures::order(totalKopecks: -1);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Сумма в копейках не может быть отрицательной.');

        $this->resolver($order)->resolve(DemoPreset::PartialUnpaid);
    }

    public function test_resolve_propagates_repository_failure(): void
    {
        /** @var DemoOrderRepositoryInterface&MockObject $orders */
        $orders = $this->createMock(DemoOrderRepositoryInterface::class);
        $orders->method('getOrder')->willThrowException(new DemoDataException('Учебный файл order.json недоступен.'));

        $this->expectException(DemoDataException::class);
        $this->expectExceptionMessage('Учебный файл order.json недоступен.');

        (new DemoScenarioResolver($orders))->resolve(DemoPreset::PartialUnpaid);
    }

    public function test_matching_preserves_client_name_and_quantity(): void
    {
        $item = DemoFixtures::matchedItem(quantity: 1, clientName: 'Одна штука');
        $order = DemoFixtures::order(items: [$item], processedCount: 1, totalCount: 1);

        $scenario = $this->resolver($order)->resolve(DemoPreset::Matching);
        $pending = $scenario->items[0];

        $this->assertInstanceOf(DemoItemRecord::class, $pending);
        $this->assertSame(1, $pending->id);
        $this->assertSame('Одна штука', $pending->clientName);
        $this->assertSame(1, $pending->quantity);
        $this->assertSame('шт.', $pending->unit);
        $this->assertSame('pending', $pending->status);
    }

    /**
     * Шесть pending-строк с количеством 100 000 проходят проверку файла,
     * но надстройка 1 875,00 ₽ × количество даёт итог выше MAX_KOPECKS.
     */
    private function pendingOrderAboveOverlayCeiling(): DemoOrderRecord
    {
        $items = [];
        for ($id = 1; $id <= 6; $id++) {
            $items[] = DemoFixtures::pendingItem(
                id: $id,
                clientName: 'Позиция '.$id,
                quantity: DemoAmountLimits::MAX_QUANTITY,
            );
        }

        return DemoFixtures::order(
            processedCount: 0,
            totalCount: 6,
            totalKopecks: 0,
            items: $items,
        );
    }

    private function resolver(DemoOrderRecord $order): DemoScenarioResolver
    {
        /** @var DemoOrderRepositoryInterface&MockObject $orders */
        $orders = $this->createMock(DemoOrderRepositoryInterface::class);
        $orders->method('getOrder')->willReturn($order);

        return new DemoScenarioResolver($orders);
    }
}
