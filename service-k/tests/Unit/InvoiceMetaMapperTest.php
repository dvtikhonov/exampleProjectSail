<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Invoice\DTO\InvoiceMetaDto;
use App\Modules\Invoice\DTO\InvoiceMetaMapper;
use PHPUnit\Framework\TestCase;

/**
 * Публичный JSON меты счёта: недоступный учебный счёт и доступное скачивание.
 */
final class InvoiceMetaMapperTest extends TestCase
{
    public function test_maps_unavailable_training_invoice(): void
    {
        $payload = InvoiceMetaMapper::toArray($this->unavailableInvoice());

        $this->assertSame([
            'demo' => 'partial-unpaid',
            'requestNumber' => '853933',
            'available' => false,
            'unavailableReason' => 'Счёт появится после подбора оставшейся позиции. Сейчас предложение готово частично.',
            'number' => 'DEMO-853933',
            'filename' => 'invoice-demo.pdf',
            'isTraining' => true,
            'note' => 'Учебный счёт. Не для реальных платежей.',
            'downloadUrl' => null,
            'paymentStatus' => 'unpaid',
        ], $payload);
    }

    public function test_maps_available_invoice_with_download_url(): void
    {
        $payload = InvoiceMetaMapper::toArray($this->availableInvoice());

        $this->assertSame('offer-ready-unpaid', $payload['demo']);
        $this->assertTrue($payload['available']);
        $this->assertNull($payload['unavailableReason']);
        $this->assertSame(
            '/api/requests/current/invoice/download?demo=offer-ready-unpaid',
            $payload['downloadUrl'],
        );
        $this->assertSame('unpaid', $payload['paymentStatus']);
        $this->assertTrue($payload['isTraining']);
    }

    public function test_maps_paid_invoice_without_download(): void
    {
        $payload = InvoiceMetaMapper::toArray($this->paidInvoice());

        $this->assertFalse($payload['available']);
        $this->assertSame(
            'Заявка уже оплачена, скачивать счёт не нужно. Компания готовит отгрузку.',
            $payload['unavailableReason'],
        );
        $this->assertNull($payload['downloadUrl']);
        $this->assertSame('paid', $payload['paymentStatus']);
    }

    private function unavailableInvoice(): InvoiceMetaDto
    {
        return new InvoiceMetaDto(
            demo: 'partial-unpaid',
            requestNumber: '853933',
            available: false,
            unavailableReason: 'Счёт появится после подбора оставшейся позиции. Сейчас предложение готово частично.',
            number: 'DEMO-853933',
            filename: 'invoice-demo.pdf',
            isTraining: true,
            note: 'Учебный счёт. Не для реальных платежей.',
            downloadUrl: null,
            paymentStatus: 'unpaid',
        );
    }

    private function availableInvoice(): InvoiceMetaDto
    {
        return new InvoiceMetaDto(
            demo: 'offer-ready-unpaid',
            requestNumber: '853933',
            available: true,
            unavailableReason: null,
            number: 'DEMO-853933',
            filename: 'invoice-demo.pdf',
            isTraining: true,
            note: 'Учебный счёт. Не для реальных платежей.',
            downloadUrl: '/api/requests/current/invoice/download?demo=offer-ready-unpaid',
            paymentStatus: 'unpaid',
        );
    }

    private function paidInvoice(): InvoiceMetaDto
    {
        return new InvoiceMetaDto(
            demo: 'paid-fulfilling',
            requestNumber: '853933',
            available: false,
            unavailableReason: 'Заявка уже оплачена, скачивать счёт не нужно. Компания готовит отгрузку.',
            number: 'DEMO-853933',
            filename: 'invoice-demo.pdf',
            isTraining: true,
            note: 'Учебный счёт. Не для реальных платежей.',
            downloadUrl: null,
            paymentStatus: 'paid',
        );
    }
}
