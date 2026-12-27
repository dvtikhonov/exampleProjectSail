<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Offer\DTO\OfferLineDto;
use App\Modules\Offer\DTO\OfferLineMapper;
use PHPUnit\Framework\TestCase;

/**
 * Публичный JSON строки предложения: matched с ценой и pending без цены.
 */
final class OfferLineMapperTest extends TestCase
{
    public function test_maps_matched_line_fields(): void
    {
        $payload = OfferLineMapper::toArray($this->matchedLine());

        $this->assertSame([
            'id' => 1,
            'clientName' => 'Труба НПВХ для наружной канализации SN4 Ду110, 3 м',
            'supplierName' => 'Труба ПВХ Sinikon DN110×3,2 SN4, 3000 мм',
            'supplierSku' => 'DEMO-001',
            'quantity' => 8,
            'unit' => 'шт.',
            'unitPriceKopecks' => 203800,
            'unitPriceFormatted' => '2 038,00 ₽',
            'lineTotalKopecks' => 1630400,
            'lineTotalFormatted' => '16 304,00 ₽',
            'shippingEta' => '2-3 рабочих дня после оплаты',
            'status' => 'matched',
            'statusLabel' => 'Подобрано',
        ], $payload);
    }

    public function test_maps_pending_line_with_null_supplier_and_price(): void
    {
        $payload = OfferLineMapper::toArray($this->pendingLine());

        $this->assertSame(10, $payload['id']);
        $this->assertSame('Тройник DN160/110 45°', $payload['clientName']);
        $this->assertNull($payload['supplierName']);
        $this->assertNull($payload['supplierSku']);
        $this->assertNull($payload['unitPriceKopecks']);
        $this->assertNull($payload['unitPriceFormatted']);
        $this->assertNull($payload['lineTotalKopecks']);
        $this->assertNull($payload['lineTotalFormatted']);
        $this->assertNull($payload['shippingEta']);
        $this->assertSame('pending', $payload['status']);
        $this->assertSame('Ожидает подбора', $payload['statusLabel']);
    }

    public function test_collection_preserves_order(): void
    {
        $payload = OfferLineMapper::collection([
            $this->matchedLine(),
            $this->pendingLine(),
        ]);

        $this->assertCount(2, $payload);
        $this->assertSame(1, $payload[0]['id']);
        $this->assertSame(10, $payload[1]['id']);
        $this->assertSame('matched', $payload[0]['status']);
        $this->assertSame('pending', $payload[1]['status']);
    }

    private function matchedLine(): OfferLineDto
    {
        return new OfferLineDto(
            id: 1,
            clientName: 'Труба НПВХ для наружной канализации SN4 Ду110, 3 м',
            supplierName: 'Труба ПВХ Sinikon DN110×3,2 SN4, 3000 мм',
            supplierSku: 'DEMO-001',
            quantity: 8,
            unit: 'шт.',
            unitPriceKopecks: 203800,
            unitPriceFormatted: '2 038,00 ₽',
            lineTotalKopecks: 1630400,
            lineTotalFormatted: '16 304,00 ₽',
            shippingEta: '2-3 рабочих дня после оплаты',
            status: 'matched',
            statusLabel: 'Подобрано',
        );
    }

    private function pendingLine(): OfferLineDto
    {
        return new OfferLineDto(
            id: 10,
            clientName: 'Тройник DN160/110 45°',
            supplierName: null,
            supplierSku: null,
            quantity: 4,
            unit: 'шт.',
            unitPriceKopecks: null,
            unitPriceFormatted: null,
            lineTotalKopecks: null,
            lineTotalFormatted: null,
            shippingEta: null,
            status: 'pending',
            statusLabel: 'Ожидает подбора',
        );
    }
}
