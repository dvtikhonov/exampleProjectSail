<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Modules\BuyerRequest\DTO\BuyerActionDto;
use App\Modules\BuyerRequest\Services\CurrentRequestService;
use App\Modules\Invoice\Contracts\InvoiceQueryInterface;
use App\Modules\Offer\Contracts\OfferLinesQueryInterface;
use App\Modules\Shared\Contracts\DemoScenarioResolverInterface;
use App\Modules\Shared\DTO\DemoScenario;
use App\Modules\Shared\Enums\DemoPreset;
use App\Modules\Shared\Exceptions\DemoDataException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Support\DemoFixtures;

/**
 * Снимок текущей заявки: статусы, шкала, следующий шаг, отказ на битых данных.
 */
final class CurrentRequestServiceTest extends TestCase
{
    public function test_show_maps_partial_unpaid_snapshot(): void
    {
        $scenario = DemoFixtures::scenario(
            processedCount: 9,
            totalCount: 10,
            totalKopecks: 13178600,
        );
        $dto = $this->service($scenario)->show(DemoPreset::PartialUnpaid);

        $this->assertSame('partial-unpaid', $dto->demo);
        $this->assertSame('853933', $dto->number);
        $this->assertSame('offer_partial', $dto->processingStatus);
        $this->assertSame('Предложение частично готово (90%)', $dto->processingStatusLabel);
        $this->assertSame('Часть позиций уже подобрана, итог предварительный.', $dto->processingStatusDescription);
        $this->assertSame('unpaid', $dto->paymentStatus);
        $this->assertSame('Не оплачено', $dto->paymentStatusLabel);
        $this->assertSame(9, $dto->processedCount);
        $this->assertSame(10, $dto->totalCount);
        $this->assertSame('RUB', $dto->currency);
        $this->assertSame('ООО Учебный покупатель', $dto->payer->name);
        $this->assertSame('0000000000', $dto->payer->inn);
        $this->assertSame('000000000', $dto->payer->kpp);
        $this->assertSame('Учебный адрес, дом 0', $dto->payer->address);
        $this->assertSame('buyer@example.com', $dto->payer->email);
        $this->assertTrue($dto->payer->isFictional);
        $this->assertSame('Вымышленные учебные реквизиты. Не для реальных платежей.', $dto->payer->note);
        $this->assertSame(
            'Подобрано 9 из 10 позиций. Итог ещё может измениться, пока не подобрана оставшаяся позиция.',
            $dto->nextStep->summary,
        );
        $this->assertTrue($dto->nextStep->buyerActionRequired);
        $this->assertSame(['wait_matching'], $this->actionCodes($dto->nextStep->buyerActions));
        $this->assertSame(
            ['Дождаться подбора оставшейся позиции'],
            $this->actionLabels($dto->nextStep->buyerActions),
        );
        $this->assertCount(6, $dto->timeline);
        $this->assertSame('offer_partial', $dto->timeline[2]->status);
        $this->assertSame('current', $dto->timeline[2]->state);
        $this->assertSame('Предложение частично готово (90%)', $dto->timeline[2]->label);
        $this->assertCount(4, $dto->availablePresets);
        $this->assertSame('matching', $dto->availablePresets[0]->value);
        $this->assertSame('Идёт подбор товаров', $dto->availablePresets[0]->label);
        $this->assertSame('partial-unpaid', $dto->offer->demo);
        $this->assertSame('partial-unpaid', $dto->invoice->demo);
    }

    /**
     * @return array<string, array{string, string, string, bool, list<string>}>
     */
    public static function nextStepProvider(): array
    {
        return [
            'received' => [
                'received',
                'unpaid',
                'Заявка принята. Дальше компания начнёт подбор товаров.',
                false,
                [],
            ],
            'matching' => [
                'matching',
                'unpaid',
                'Сейчас подбираем товары. От вас пока ничего не требуется.',
                false,
                [],
            ],
            'offer partial' => [
                'offer_partial',
                'unpaid',
                'Подобрано 1 из 2 позиций. Итог ещё может измениться, пока не подобрана оставшаяся позиция.',
                true,
                ['wait_matching'],
            ],
            'offer ready unpaid' => [
                'offer_ready',
                'unpaid',
                'Предложение готово. Скачайте счёт и оплатите его.',
                true,
                ['download_invoice', 'pay_invoice'],
            ],
            'offer ready paid' => [
                'offer_ready',
                'paid',
                'Предложение готово и оплачено.',
                false,
                [],
            ],
            'fulfilling' => [
                'fulfilling',
                'paid',
                'Оплата получена. Компания готовит отгрузку, дополнительных действий не требуется.',
                false,
                [],
            ],
            'shipped' => [
                'shipped',
                'paid',
                'Заявка отгружена.',
                false,
                [],
            ],
        ];
    }

    /**
     * @param  list<string>  $buyerActions
     */
    #[DataProvider('nextStepProvider')]
    public function test_show_builds_next_step_for_each_processing_status(
        string $processingStatus,
        string $paymentStatus,
        string $summary,
        bool $buyerActionRequired,
        array $buyerActions,
    ): void {
        $scenario = DemoFixtures::scenario(
            processingStatus: $processingStatus,
            paymentStatus: $paymentStatus,
        );

        $nextStep = $this->service($scenario)->show(DemoPreset::PartialUnpaid)->nextStep;

        $this->assertSame($summary, $nextStep->summary);
        $this->assertSame($buyerActionRequired, $nextStep->buyerActionRequired);
        $this->assertSame($buyerActions, $this->actionCodes($nextStep->buyerActions));
    }

    public function test_timeline_marks_received_as_current_and_rest_upcoming(): void
    {
        $dto = $this->service(DemoFixtures::scenario(processingStatus: 'received'))
            ->show(DemoPreset::PartialUnpaid);

        $this->assertSame(
            ['current', 'upcoming', 'upcoming', 'upcoming', 'upcoming', 'upcoming'],
            array_map(static fn ($step): string => $step->state, $dto->timeline),
        );
        $this->assertSame('Заявка принята', $dto->timeline[0]->label);
        $this->assertSame('Компания получила список товаров.', $dto->timeline[0]->description);
    }

    public function test_timeline_marks_previous_steps_done_and_later_upcoming(): void
    {
        $dto = $this->service(DemoFixtures::scenario(processingStatus: 'matching'))
            ->show(DemoPreset::Matching);

        $this->assertSame(
            ['done', 'current', 'upcoming', 'upcoming', 'upcoming', 'upcoming'],
            array_map(static fn ($step): string => $step->state, $dto->timeline),
        );
        $this->assertSame('Подбираем товары', $dto->processingStatusLabel);
        $this->assertSame('Подбираем товары', $dto->timeline[1]->label);
        $this->assertSame('Предложение частично готово', $dto->timeline[2]->label);
    }

    public function test_timeline_marks_shipped_as_last_current_step(): void
    {
        $dto = $this->service(DemoFixtures::scenario(
            processingStatus: 'shipped',
            paymentStatus: 'paid',
        ))->show(DemoPreset::PaidFulfilling);

        $this->assertSame(
            ['done', 'done', 'done', 'done', 'done', 'current'],
            array_map(static fn ($step): string => $step->state, $dto->timeline),
        );
        $this->assertSame('Отгружено', $dto->timeline[5]->label);
        $this->assertSame('Оплачено', $dto->paymentStatusLabel);
    }

    public function test_partial_label_without_total_count_omits_percent(): void
    {
        $dto = $this->service(DemoFixtures::scenario(
            processedCount: 0,
            totalCount: 0,
        ))->show(DemoPreset::PartialUnpaid);

        $this->assertSame('Предложение частично готово', $dto->processingStatusLabel);
        $this->assertSame('Предложение частично готово', $dto->timeline[2]->label);
        $this->assertSame(
            'Подобрано 0 из 0 позиций. Итог ещё может измениться, пока не подобраны оставшиеся позиции.',
            $dto->nextStep->summary,
        );
    }

    /**
     * @return array<string, array{int, int, string}>
     */
    public static function remainingPositionsSummaryProvider(): array
    {
        return [
            'one remaining' => [
                9,
                10,
                'Подобрано 9 из 10 позиций. Итог ещё может измениться, пока не подобрана оставшаяся позиция.',
            ],
            'two remaining' => [
                8,
                10,
                'Подобрано 8 из 10 позиций. Итог ещё может измениться, пока не подобраны 2 оставшиеся позиции.',
            ],
            'five remaining' => [
                5,
                10,
                'Подобрано 5 из 10 позиций. Итог ещё может измениться, пока не подобраны 5 оставшихся позиций.',
            ],
            'twenty one remaining' => [
                0,
                21,
                'Подобрано 0 из 21 позиций. Итог ещё может измениться, пока не подобрана 21 оставшаяся позиция.',
            ],
        ];
    }

    #[DataProvider('remainingPositionsSummaryProvider')]
    public function test_partial_next_step_declines_remaining_positions(
        int $processedCount,
        int $totalCount,
        string $expectedSummary,
    ): void {
        $dto = $this->service(DemoFixtures::scenario(
            processedCount: $processedCount,
            totalCount: $totalCount,
        ))->show(DemoPreset::PartialUnpaid);

        $this->assertSame($expectedSummary, $dto->nextStep->summary);
        $this->assertCount(1, $dto->nextStep->buyerActions);
        $this->assertSame('wait_matching', $dto->nextStep->buyerActions[0]->code);
    }

    /**
     * @return array<string, array{int, int, string}>
     */
    public static function remainingPositionsActionLabelProvider(): array
    {
        return [
            'one remaining' => [9, 10, 'Дождаться подбора оставшейся позиции'],
            'two remaining' => [8, 10, 'Дождаться подбора 2 оставшихся позиций'],
            'five remaining' => [5, 10, 'Дождаться подбора 5 оставшихся позиций'],
            'twenty one remaining' => [0, 21, 'Дождаться подбора 21 оставшейся позиции'],
        ];
    }

    #[DataProvider('remainingPositionsActionLabelProvider')]
    public function test_partial_next_step_sends_ready_wait_matching_label(
        int $processedCount,
        int $totalCount,
        string $expectedLabel,
    ): void {
        $dto = $this->service(DemoFixtures::scenario(
            processedCount: $processedCount,
            totalCount: $totalCount,
        ))->show(DemoPreset::PartialUnpaid);

        $this->assertSame([$expectedLabel], $this->actionLabels($dto->nextStep->buyerActions));
    }

    /**
     * @return array<string, array{int, int, string}>
     */
    public static function partialPercentProvider(): array
    {
        return [
            'one of one' => [1, 1, 'Предложение частично готово (100%)'],
            'one of three rounds to 33' => [1, 3, 'Предложение частично готово (33%)'],
            'two of three rounds to 67' => [2, 3, 'Предложение частично готово (67%)'],
            'zero of ten' => [0, 10, 'Предложение частично готово (0%)'],
            'nine of ten' => [9, 10, 'Предложение частично готово (90%)'],
        ];
    }

    #[DataProvider('partialPercentProvider')]
    public function test_partial_label_rounds_percent_of_processed_positions(
        int $processedCount,
        int $totalCount,
        string $expectedLabel,
    ): void {
        $dto = $this->service(DemoFixtures::scenario(
            processedCount: $processedCount,
            totalCount: $totalCount,
        ))->show(DemoPreset::PartialUnpaid);

        $this->assertSame($expectedLabel, $dto->processingStatusLabel);
        $this->assertSame($expectedLabel, $dto->timeline[2]->label);
    }

    public function test_available_presets_lists_all_demo_values(): void
    {
        $presets = $this->service(DemoFixtures::scenario())->show(DemoPreset::PartialUnpaid)->availablePresets;

        $this->assertSame(
            ['matching', 'partial-unpaid', 'offer-ready-unpaid', 'paid-fulfilling'],
            array_map(static fn ($preset): string => $preset->value, $presets),
        );
        $this->assertSame('Идёт подбор товаров', $presets[0]->label);
        $this->assertSame('Частичное предложение, не оплачено', $presets[1]->label);
        $this->assertSame('Предложение готово, не оплачено', $presets[2]->label);
        $this->assertSame('Оплачено, готовим отгрузку', $presets[3]->label);
    }

    public function test_show_maps_non_fictional_payer_with_empty_kpp(): void
    {
        $scenario = DemoFixtures::scenario(
            payer: DemoFixtures::payer(
                name: 'ИП Тест',
                inn: '123456789012',
                kpp: '',
                isFictional: false,
                note: '',
            ),
        );

        $payer = $this->service($scenario)->show(DemoPreset::PartialUnpaid)->payer;

        $this->assertSame('ИП Тест', $payer->name);
        $this->assertSame('123456789012', $payer->inn);
        $this->assertSame('', $payer->kpp);
        $this->assertFalse($payer->isFictional);
        $this->assertSame('', $payer->note);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidStatusProvider(): array
    {
        return [
            'unknown processing' => ['unknown', 'unpaid'],
            'unknown payment' => ['matching', 'refunded'],
            'empty processing' => ['', 'unpaid'],
            'empty payment' => ['matching', ''],
            'uppercase processing' => ['MATCHING', 'unpaid'],
            'uppercase payment' => ['matching', 'UNPAID'],
            'both unknown' => ['draft', 'pending'],
        ];
    }

    #[DataProvider('invalidStatusProvider')]
    public function test_show_rejects_unknown_statuses(string $processingStatus, string $paymentStatus): void
    {
        $scenario = DemoFixtures::scenario(
            processingStatus: $processingStatus,
            paymentStatus: $paymentStatus,
        );

        $this->expectException(DemoDataException::class);
        $this->expectExceptionMessage('Демо-сценарий содержит неизвестный статус.');

        $this->service($scenario)->show(DemoPreset::PartialUnpaid);
    }

    public function test_show_does_not_query_offer_or_invoice_when_status_is_invalid(): void
    {
        $scenario = DemoFixtures::scenario(processingStatus: 'broken');
        /** @var DemoScenarioResolverInterface&MockObject $scenarios */
        $scenarios = $this->createMock(DemoScenarioResolverInterface::class);
        $scenarios->method('resolve')->willReturn($scenario);
        /** @var OfferLinesQueryInterface&MockObject $offerLines */
        $offerLines = $this->createMock(OfferLinesQueryInterface::class);
        $offerLines->expects($this->never())->method('lines');
        /** @var InvoiceQueryInterface&MockObject $invoices */
        $invoices = $this->createMock(InvoiceQueryInterface::class);
        $invoices->expects($this->never())->method('meta');

        $this->expectException(DemoDataException::class);

        (new CurrentRequestService($scenarios, $offerLines, $invoices))->show(DemoPreset::PartialUnpaid);
    }

    public function test_show_passes_the_same_scenario_to_offer_and_invoice(): void
    {
        $scenario = DemoFixtures::scenario(preset: DemoPreset::OfferReadyUnpaid, processingStatus: 'offer_ready');
        /** @var DemoScenarioResolverInterface&MockObject $scenarios */
        $scenarios = $this->createMock(DemoScenarioResolverInterface::class);
        $scenarios->expects($this->once())->method('resolve')->with(DemoPreset::OfferReadyUnpaid)->willReturn($scenario);
        /** @var OfferLinesQueryInterface&MockObject $offerLines */
        $offerLines = $this->createMock(OfferLinesQueryInterface::class);
        $offerLines->expects($this->once())
            ->method('lines')
            ->with($scenario)
            ->willReturn(DemoFixtures::offerLines('offer-ready-unpaid'));
        /** @var InvoiceQueryInterface&MockObject $invoices */
        $invoices = $this->createMock(InvoiceQueryInterface::class);
        $invoices->expects($this->once())
            ->method('meta')
            ->with($scenario)
            ->willReturn(DemoFixtures::invoiceMeta('offer-ready-unpaid'));

        $dto = (new CurrentRequestService($scenarios, $offerLines, $invoices))->show(DemoPreset::OfferReadyUnpaid);

        $this->assertSame('offer-ready-unpaid', $dto->offer->demo);
        $this->assertSame('offer-ready-unpaid', $dto->invoice->demo);
    }

    public function test_show_propagates_resolver_failure(): void
    {
        /** @var DemoScenarioResolverInterface&MockObject $scenarios */
        $scenarios = $this->createMock(DemoScenarioResolverInterface::class);
        $scenarios->method('resolve')->willThrowException(new DemoDataException('нет сценария'));
        /** @var OfferLinesQueryInterface&MockObject $offerLines */
        $offerLines = $this->createMock(OfferLinesQueryInterface::class);
        /** @var InvoiceQueryInterface&MockObject $invoices */
        $invoices = $this->createMock(InvoiceQueryInterface::class);

        $this->expectException(DemoDataException::class);
        $this->expectExceptionMessage('нет сценария');

        (new CurrentRequestService($scenarios, $offerLines, $invoices))->show(DemoPreset::Matching);
    }

    public function test_offer_ready_unpaid_requires_invoice_download_and_payment(): void
    {
        $dto = $this->service(DemoFixtures::scenario(
            preset: DemoPreset::OfferReadyUnpaid,
            processingStatus: 'offer_ready',
            paymentStatus: 'unpaid',
            processedCount: 2,
            totalCount: 2,
        ))->show(DemoPreset::OfferReadyUnpaid);

        $this->assertSame('Предложение готово', $dto->processingStatusLabel);
        $this->assertTrue($dto->nextStep->buyerActionRequired);
        $this->assertSame(['download_invoice', 'pay_invoice'], $this->actionCodes($dto->nextStep->buyerActions));
        $this->assertSame(['Скачать счёт', 'Оплатить по счёту'], $this->actionLabels($dto->nextStep->buyerActions));
        $this->assertSame('current', $dto->timeline[3]->state);
        $this->assertSame('done', $dto->timeline[2]->state);
        $this->assertSame('upcoming', $dto->timeline[4]->state);
    }

    private function service(DemoScenario $scenario): CurrentRequestService
    {
        /** @var DemoScenarioResolverInterface&MockObject $scenarios */
        $scenarios = $this->createMock(DemoScenarioResolverInterface::class);
        $scenarios->method('resolve')->willReturn($scenario);
        /** @var OfferLinesQueryInterface&MockObject $offerLines */
        $offerLines = $this->createMock(OfferLinesQueryInterface::class);
        $offerLines->method('lines')->willReturn(DemoFixtures::offerLines($scenario->preset->value));
        /** @var InvoiceQueryInterface&MockObject $invoices */
        $invoices = $this->createMock(InvoiceQueryInterface::class);
        $invoices->method('meta')->willReturn(DemoFixtures::invoiceMeta($scenario->preset->value));

        return new CurrentRequestService($scenarios, $offerLines, $invoices);
    }

    /**
     * @param  list<BuyerActionDto>  $actions
     * @return list<string>
     */
    private function actionCodes(array $actions): array
    {
        return array_map(static fn (BuyerActionDto $action): string => $action->code, $actions);
    }

    /**
     * @param  list<BuyerActionDto>  $actions
     * @return list<string>
     */
    private function actionLabels(array $actions): array
    {
        return array_map(static fn (BuyerActionDto $action): string => $action->label, $actions);
    }
}
