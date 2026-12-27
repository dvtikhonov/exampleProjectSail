<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Modules\Invoice\DTO\InvoiceMetaDto;
use App\Modules\Offer\DTO\OfferLinesDto;
use App\Modules\Offer\DTO\OfferTotalsDto;
use App\Modules\Shared\DTO\DemoItemRecord;
use App\Modules\Shared\DTO\DemoOrderRecord;
use App\Modules\Shared\DTO\DemoScenario;
use App\Modules\Shared\DTO\InvoiceRecord;
use App\Modules\Shared\DTO\PayerRecord;
use App\Modules\Shared\Enums\Currency;
use App\Modules\Shared\Enums\DemoPreset;

/**
 * Учебные снимки заявки для unit-тестов сервисов.
 */
final class DemoFixtures
{
    public static function payer(
        string $name = 'ООО Учебный покупатель',
        string $inn = '0000000000',
        string $kpp = '000000000',
        string $address = 'Учебный адрес, дом 0',
        string $email = 'buyer@example.com',
        bool $isFictional = true,
        string $note = 'Вымышленные учебные реквизиты. Не для реальных платежей.',
    ): PayerRecord {
        return new PayerRecord(
            name: $name,
            inn: $inn,
            kpp: $kpp,
            address: $address,
            email: $email,
            isFictional: $isFictional,
            note: $note,
        );
    }

    public static function invoice(
        string $number = 'DEMO-853933',
        string $filename = 'invoice-demo.pdf',
        bool $isTraining = true,
        string $note = 'Учебный счёт. Не для реальных платежей.',
    ): InvoiceRecord {
        return new InvoiceRecord(
            number: $number,
            filename: $filename,
            isTraining: $isTraining,
            note: $note,
        );
    }

    public static function matchedItem(
        int $id = 1,
        string $clientName = 'Труба НПВХ для наружной канализации SN4 Ду110, 3 м',
        string $supplierName = 'Труба ПВХ Sinikon DN110×3,2 SN4, 3000 мм',
        string $supplierSku = 'DEMO-001',
        int $quantity = 8,
        string $unit = 'шт.',
        ?int $unitPriceKopecks = 203800,
        ?int $lineTotalKopecks = 1630400,
        ?string $shippingEta = '2-3 рабочих дня после оплаты',
        string $status = 'matched',
    ): DemoItemRecord {
        return new DemoItemRecord(
            id: $id,
            clientName: $clientName,
            supplierName: $supplierName,
            supplierSku: $supplierSku,
            quantity: $quantity,
            unit: $unit,
            unitPriceKopecks: $unitPriceKopecks,
            lineTotalKopecks: $lineTotalKopecks,
            shippingEta: $shippingEta,
            status: $status,
        );
    }

    public static function pendingItem(
        int $id = 10,
        string $clientName = 'Тройник DN160/110 45°',
        int $quantity = 4,
        string $unit = 'шт.',
        ?string $supplierName = null,
        ?string $supplierSku = null,
        ?int $unitPriceKopecks = null,
        ?int $lineTotalKopecks = null,
        ?string $shippingEta = null,
        string $status = 'pending',
    ): DemoItemRecord {
        return new DemoItemRecord(
            id: $id,
            clientName: $clientName,
            supplierName: $supplierName,
            supplierSku: $supplierSku,
            quantity: $quantity,
            unit: $unit,
            unitPriceKopecks: $unitPriceKopecks,
            lineTotalKopecks: $lineTotalKopecks,
            shippingEta: $shippingEta,
            status: $status,
        );
    }

    /**
     * @param  list<DemoItemRecord>|null  $items
     */
    public static function order(
        string $number = '853933',
        string $paymentStatus = 'unpaid',
        int $processedCount = 1,
        int $totalCount = 2,
        Currency $currency = Currency::Rub,
        int $totalKopecks = 1630400,
        ?PayerRecord $payer = null,
        ?InvoiceRecord $invoice = null,
        ?array $items = null,
        string $processingNote = 'Учебная заявка.',
    ): DemoOrderRecord {
        return new DemoOrderRecord(
            number: $number,
            paymentStatus: $paymentStatus,
            processedCount: $processedCount,
            totalCount: $totalCount,
            currency: $currency,
            totalKopecks: $totalKopecks,
            payer: $payer ?? self::payer(),
            invoice: $invoice ?? self::invoice(),
            items: $items ?? [self::matchedItem(), self::pendingItem()],
            processingNote: $processingNote,
        );
    }

    /**
     * Снимок как в storage/demo/order.json: 9 из 10, итог 131 786,00 ₽.
     */
    public static function trainingOrder(): DemoOrderRecord
    {
        return self::order(
            processedCount: 9,
            totalCount: 10,
            totalKopecks: 13178600,
            items: [
                self::matchedItem(),
                self::matchedItem(2, 'Труба НПВХ SN4 Ду110, 2 м', 'Труба ПВХ для наружной канализации DN110 SN4, 2000 мм', 'DEMO-002', 32, 'шт.', 90500, 2896000),
                self::matchedItem(3, 'Отвод DN110 45°', 'Отвод ПВХ для наружной канализации DN110, 45°', 'DEMO-003', 12, 'шт.', 41000, 492000),
                self::matchedItem(4, 'Отвод DN110 87°', 'Отвод ПВХ для наружной канализации DN110, 87°', 'DEMO-004', 10, 'шт.', 45500, 455000),
                self::matchedItem(5, 'Тройник DN110 45°', 'Тройник ПВХ для наружной канализации DN110, 45°', 'DEMO-005', 6, 'шт.', 98000, 588000),
                self::matchedItem(6, 'Муфта DN110', 'Муфта ПВХ соединительная для наружной канализации DN110', 'DEMO-006', 14, 'шт.', 26500, 371000),
                self::matchedItem(7, 'Заглушка DN110', 'Заглушка ПВХ для наружной канализации DN110', 'DEMO-007', 8, 'шт.', 19000, 152000),
                self::matchedItem(8, 'Труба DN160, 3 м', 'Труба ПВХ для наружной канализации DN160 SN4, 3000 мм', 'DEMO-008', 10, 'шт.', 487000, 4870000, '5-7 рабочих дней после оплаты'),
                self::matchedItem(9, 'Клапан обратный DN110', 'Клапан обратный канализационный DN110', 'DEMO-009', 2, 'шт.', 862100, 1724200, '5-7 рабочих дней после оплаты'),
                self::pendingItem(),
            ],
        );
    }

    /**
     * @param  list<DemoItemRecord>|null  $items
     */
    public static function scenario(
        DemoPreset $preset = DemoPreset::PartialUnpaid,
        string $number = '853933',
        string $processingStatus = 'offer_partial',
        string $paymentStatus = 'unpaid',
        int $processedCount = 1,
        int $totalCount = 2,
        Currency $currency = Currency::Rub,
        int $totalKopecks = 1630400,
        ?PayerRecord $payer = null,
        ?InvoiceRecord $invoice = null,
        ?array $items = null,
        bool $invoiceAvailable = false,
        ?string $invoiceUnavailableReason = null,
        bool $totalIsPreliminary = true,
        string $totalNote = 'Сумма предварительная.',
    ): DemoScenario {
        return new DemoScenario(
            preset: $preset,
            number: $number,
            processingStatus: $processingStatus,
            paymentStatus: $paymentStatus,
            processedCount: $processedCount,
            totalCount: $totalCount,
            currency: $currency,
            totalKopecks: $totalKopecks,
            payer: $payer ?? self::payer(),
            invoice: $invoice ?? self::invoice(),
            items: $items ?? [self::matchedItem(), self::pendingItem()],
            invoiceAvailable: $invoiceAvailable,
            invoiceUnavailableReason: $invoiceUnavailableReason,
            totalIsPreliminary: $totalIsPreliminary,
            totalNote: $totalNote,
        );
    }

    public static function offerLines(string $demo = 'partial-unpaid'): OfferLinesDto
    {
        return new OfferLinesDto(
            demo: $demo,
            requestNumber: '853933',
            lines: [],
            totals: new OfferTotalsDto(
                matchedTotalKopecks: 0,
                matchedTotalFormatted: '—',
                processedCount: 0,
                totalCount: 0,
                isPreliminary: true,
                note: 'stub',
            ),
        );
    }

    public static function invoiceMeta(string $demo = 'partial-unpaid'): InvoiceMetaDto
    {
        return new InvoiceMetaDto(
            demo: $demo,
            requestNumber: '853933',
            available: false,
            unavailableReason: null,
            number: 'DEMO-853933',
            filename: 'invoice-demo.pdf',
            isTraining: true,
            note: 'Учебный счёт. Не для реальных платежей.',
            downloadUrl: null,
            paymentStatus: 'unpaid',
        );
    }
}
