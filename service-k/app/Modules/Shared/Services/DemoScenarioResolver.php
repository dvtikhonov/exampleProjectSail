<?php

declare(strict_types=1);

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Contracts\DemoOrderRepositoryInterface;
use App\Modules\Shared\Contracts\DemoScenarioResolverInterface;
use App\Modules\Shared\DTO\DemoAmountLimits;
use App\Modules\Shared\DTO\DemoItemRecord;
use App\Modules\Shared\DTO\DemoOrderRecord;
use App\Modules\Shared\DTO\DemoScenario;
use App\Modules\Shared\DTO\MatchingCopy;
use App\Modules\Shared\DTO\Money;
use App\Modules\Shared\DTO\RemainingPositionsCopy;
use App\Modules\Shared\Enums\DemoPreset;

/**
 * Накладывает демо-пресет на учебный order.json.
 *
 * Источник истины для основного экрана — partial-unpaid: позиции как в файле,
 * статус обработки, итог и доступность счёта — из фактического состава строк.
 * Оплата на экране всегда из пресета: paymentStatus из order.json не используется.
 * Для offer-ready все pending-позиции получают учебное предложение поставщика.
 */
final class DemoScenarioResolver implements DemoScenarioResolverInterface
{
    private const TRAINING_PENDING_CLIENT_NAME = 'Тройник DN160/110 45°';

    private const DEMO_SUPPLIER_NAME = 'Тройник ПВХ для наружной канализации DN160/110, 45°';

    private const DEMO_UNIT_PRICE_KOPECKS = 187500;

    private const DEMO_SHIPPING_ETA = '5-7 рабочих дней после оплаты';

    public function __construct(
        private readonly DemoOrderRepositoryInterface $orders,
    ) {}

    /**
     * {@inheritdoc}
     */
    public function resolve(DemoPreset $preset): DemoScenario
    {
        $order = $this->orders->getOrder();

        return match ($preset) {
            DemoPreset::PartialUnpaid => $this->partialUnpaid($order),
            DemoPreset::Matching => $this->matching($order),
            DemoPreset::OfferReadyUnpaid => $this->offerReadyUnpaid($order),
            DemoPreset::PaidFulfilling => $this->paidFulfilling($order),
        };
    }

    /**
     * Показывает order.json как есть и выводит статус из состава позиций.
     *
     * Все строки matched — готовое неоплаченное предложение.
     * Ни одной matched — ещё идёт подбор. Иначе предложение частичное.
     * Оплата всегда unpaid: значение paymentStatus из файла на этот пресет не влияет.
     */
    private function partialUnpaid(DemoOrderRecord $order): DemoScenario
    {
        $processedCount = $this->countMatched($order->items);
        $totalCount = count($order->items);
        $total = new Money($order->totalKopecks, $order->currency);

        if ($totalCount > 0 && $processedCount === $totalCount) {
            return new DemoScenario(
                preset: DemoPreset::PartialUnpaid,
                number: $order->number,
                processingStatus: 'offer_ready',
                paymentStatus: 'unpaid',
                processedCount: $processedCount,
                totalCount: $totalCount,
                currency: $order->currency,
                totalKopecks: $order->totalKopecks,
                payer: $order->payer,
                invoice: $order->invoice,
                items: $order->items,
                invoiceAvailable: true,
                invoiceUnavailableReason: null,
                totalIsPreliminary: false,
                totalNote: 'Все позиции подобраны. Итог по составу предложения: '.$total->format()
                    .'. Счёт учебный и не предназначен для реальной оплаты.',
            );
        }

        if ($processedCount === 0) {
            return new DemoScenario(
                preset: DemoPreset::PartialUnpaid,
                number: $order->number,
                processingStatus: 'matching',
                paymentStatus: 'unpaid',
                processedCount: 0,
                totalCount: $totalCount,
                currency: $order->currency,
                totalKopecks: 0,
                payer: $order->payer,
                invoice: $order->invoice,
                items: $order->items,
                invoiceAvailable: false,
                invoiceUnavailableReason: MatchingCopy::invoiceUnavailableReason(),
                totalIsPreliminary: true,
                totalNote: MatchingCopy::totalNote(),
            );
        }

        $remaining = RemainingPositionsCopy::count($processedCount, $totalCount);

        return new DemoScenario(
            preset: DemoPreset::PartialUnpaid,
            number: $order->number,
            processingStatus: 'offer_partial',
            paymentStatus: 'unpaid',
            processedCount: $processedCount,
            totalCount: $totalCount,
            currency: $order->currency,
            totalKopecks: $order->totalKopecks,
            payer: $order->payer,
            invoice: $order->invoice,
            items: $order->items,
            invoiceAvailable: false,
            invoiceUnavailableReason: RemainingPositionsCopy::invoiceUnavailableReason($remaining),
            totalIsPreliminary: true,
            totalNote: RemainingPositionsCopy::partialTotalNote(
                $processedCount,
                $totalCount,
                $total->format(),
            ),
        );
    }

    private function matching(DemoOrderRecord $order): DemoScenario
    {
        $items = array_map(
            static fn (DemoItemRecord $item): DemoItemRecord => $item->asPending(),
            $order->items,
        );

        return new DemoScenario(
            preset: DemoPreset::Matching,
            number: $order->number,
            processingStatus: 'matching',
            paymentStatus: 'unpaid',
            processedCount: 0,
            totalCount: $order->totalCount,
            currency: $order->currency,
            totalKopecks: 0,
            payer: $order->payer,
            invoice: $order->invoice,
            items: $items,
            invoiceAvailable: false,
            invoiceUnavailableReason: MatchingCopy::invoiceUnavailableReason(),
            totalIsPreliminary: true,
            totalNote: MatchingCopy::totalNote(),
        );
    }

    private function offerReadyUnpaid(DemoOrderRecord $order): DemoScenario
    {
        $items = $this->completePendingItems($order->items);
        $processedCount = $this->countMatched($items);
        $allMatched = $processedCount === count($items);
        $remaining = RemainingPositionsCopy::count($processedCount, count($items));
        $totalKopecks = $this->sumMatched($items);
        DemoAmountLimits::assertKopecks($totalKopecks, 'totalKopecks');
        $total = new Money($totalKopecks, $order->currency);

        return new DemoScenario(
            preset: DemoPreset::OfferReadyUnpaid,
            number: $order->number,
            processingStatus: 'offer_ready',
            paymentStatus: 'unpaid',
            processedCount: $processedCount,
            totalCount: $order->totalCount,
            currency: $order->currency,
            totalKopecks: $totalKopecks,
            payer: $order->payer,
            invoice: $order->invoice,
            items: $items,
            invoiceAvailable: $allMatched,
            invoiceUnavailableReason: $allMatched
                ? null
                : RemainingPositionsCopy::invoiceUnavailableReason($remaining),
            totalIsPreliminary: ! $allMatched,
            totalNote: $allMatched
                ? 'Все позиции подобраны. Итог по составу предложения: '.$total->format()
                    .'. Счёт учебный и не предназначен для реальной оплаты.'
                : 'Сумма предварительная: подобрано '.$processedCount.' из '.count($items)
                    .' позиций. Итого сейчас: '.$total->format().'.',
        );
    }

    private function paidFulfilling(DemoOrderRecord $order): DemoScenario
    {
        $ready = $this->offerReadyUnpaid($order);
        $total = new Money($ready->totalKopecks, $ready->currency);

        return new DemoScenario(
            preset: DemoPreset::PaidFulfilling,
            number: $ready->number,
            processingStatus: 'fulfilling',
            paymentStatus: 'paid',
            processedCount: $ready->processedCount,
            totalCount: $ready->totalCount,
            currency: $ready->currency,
            totalKopecks: $ready->totalKopecks,
            payer: $ready->payer,
            invoice: $ready->invoice,
            items: $ready->items,
            invoiceAvailable: false,
            invoiceUnavailableReason: 'Заявка уже оплачена, скачивать счёт не нужно. Компания готовит отгрузку.',
            totalIsPreliminary: $ready->totalIsPreliminary,
            totalNote: 'Заявка оплачена. Компания готовит отгрузку. Итог: '.$total->format().'.',
        );
    }

    /**
     * Дополняет все pending-строки учебным предложением, чтобы «готовое» демо
     * не зависело от того, что незакрытая позиция всегда десятая.
     *
     * @param  list<DemoItemRecord>  $items
     * @return list<DemoItemRecord>
     */
    private function completePendingItems(array $items): array
    {
        $completed = [];

        foreach ($items as $item) {
            if (! $item->isPending()) {
                $completed[] = $item;

                continue;
            }

            $completed[] = $item->asMatched(
                $this->demoSupplierName($item),
                $this->demoSupplierSku($item),
                self::DEMO_UNIT_PRICE_KOPECKS,
                self::DEMO_SHIPPING_ETA,
            );
        }

        return $completed;
    }

    /**
     * Учебное имя поставщика: для учебной строки тройника — как в README,
     * для любой другой pending-строки — исходное наименование клиента.
     */
    private function demoSupplierName(DemoItemRecord $item): string
    {
        if ($item->clientName === self::TRAINING_PENDING_CLIENT_NAME) {
            return self::DEMO_SUPPLIER_NAME;
        }

        return $item->clientName;
    }

    /**
     * Артикул демо-надстройки совпадает с номером позиции: DEMO-010 для id 10.
     */
    private function demoSupplierSku(DemoItemRecord $item): string
    {
        return sprintf('DEMO-%03d', $item->id);
    }

    /**
     * @param  list<DemoItemRecord>  $items
     */
    private function countMatched(array $items): int
    {
        $count = 0;

        foreach ($items as $item) {
            if ($item->isMatched()) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Итог по дополненному составу. Потолок MAX_KOPECKS проверяется после суммы:
     * чтение JSON ограничивает исходные строки, а надстройка считает 1 875,00 ₽ × количество.
     *
     * @param  list<DemoItemRecord>  $items
     */
    private function sumMatched(array $items): int
    {
        $sum = 0;

        foreach ($items as $item) {
            if ($item->isMatched() && $item->lineTotalKopecks !== null) {
                $sum += $item->lineTotalKopecks;
            }
        }

        return $sum;
    }
}
