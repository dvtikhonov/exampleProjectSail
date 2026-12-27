<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Modules\Invoice\Services\InvoiceService;
use App\Modules\Shared\Contracts\InvoiceFileRepositoryInterface;
use App\Modules\Shared\Enums\DemoPreset;
use App\Modules\Shared\Exceptions\InvoiceNotAvailableException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Support\DemoFixtures;

/**
 * Мета учебного счёта и скачивание PDF.
 */
final class InvoiceServiceTest extends TestCase
{
    public function test_meta_when_invoice_available_builds_download_url(): void
    {
        $scenario = DemoFixtures::scenario(
            preset: DemoPreset::OfferReadyUnpaid,
            processingStatus: 'offer_ready',
            invoiceAvailable: true,
            invoiceUnavailableReason: null,
            paymentStatus: 'unpaid',
        );

        [$service, $files] = $this->serviceWithFiles();
        $files->expects($this->once())->method('exists')->willReturn(true);

        $meta = $service->meta($scenario);

        $this->assertSame('offer-ready-unpaid', $meta->demo);
        $this->assertSame('853933', $meta->requestNumber);
        $this->assertTrue($meta->available);
        $this->assertNull($meta->unavailableReason);
        $this->assertSame('DEMO-853933', $meta->number);
        $this->assertSame('invoice-demo.pdf', $meta->filename);
        $this->assertTrue($meta->isTraining);
        $this->assertSame('Учебный счёт. Не для реальных платежей.', $meta->note);
        $this->assertSame('/api/requests/current/invoice/download?demo=offer-ready-unpaid', $meta->downloadUrl);
        $this->assertSame('unpaid', $meta->paymentStatus);
    }

    public function test_meta_when_invoice_unavailable_keeps_reason_and_hides_url(): void
    {
        $reason = 'Счёт появится после подбора товаров. Сейчас компания ещё готовит предложение.';
        $scenario = DemoFixtures::scenario(
            preset: DemoPreset::Matching,
            processingStatus: 'matching',
            invoiceAvailable: false,
            invoiceUnavailableReason: $reason,
        );

        $meta = $this->service()->meta($scenario);

        $this->assertFalse($meta->available);
        $this->assertSame($reason, $meta->unavailableReason);
        $this->assertNull($meta->downloadUrl);
        $this->assertSame('matching', $meta->demo);
    }

    public function test_meta_when_pdf_missing_hides_download_and_explains_reason(): void
    {
        $scenario = DemoFixtures::scenario(
            preset: DemoPreset::OfferReadyUnpaid,
            processingStatus: 'offer_ready',
            invoiceAvailable: true,
            invoiceUnavailableReason: null,
            paymentStatus: 'unpaid',
        );
        [$service, $files] = $this->serviceWithFiles();
        $files->expects($this->once())->method('exists')->willReturn(false);

        $meta = $service->meta($scenario);

        $this->assertFalse($meta->available);
        $this->assertSame(
            'Учебный файл счёта недоступен. Скачивание временно невозможно.',
            $meta->unavailableReason,
        );
        $this->assertNull($meta->downloadUrl);
        $this->assertSame('offer-ready-unpaid', $meta->demo);
        $this->assertSame('invoice-demo.pdf', $meta->filename);
    }

    public function test_meta_when_scenario_unavailable_keeps_preset_reason_even_if_pdf_missing(): void
    {
        $reason = 'Счёт появится после подбора товаров. Сейчас компания ещё готовит предложение.';
        $scenario = DemoFixtures::scenario(
            preset: DemoPreset::Matching,
            processingStatus: 'matching',
            invoiceAvailable: false,
            invoiceUnavailableReason: $reason,
        );
        [$service, $files] = $this->serviceWithFiles();
        $files->expects($this->never())->method('exists');

        $meta = $service->meta($scenario);

        $this->assertFalse($meta->available);
        $this->assertSame($reason, $meta->unavailableReason);
        $this->assertNull($meta->downloadUrl);
    }

    public function test_meta_when_unavailable_without_reason_keeps_null_reason(): void
    {
        $scenario = DemoFixtures::scenario(
            invoiceAvailable: false,
            invoiceUnavailableReason: null,
        );

        $meta = $this->service()->meta($scenario);

        $this->assertFalse($meta->available);
        $this->assertNull($meta->unavailableReason);
        $this->assertNull($meta->downloadUrl);
    }

    public function test_meta_maps_paid_status_and_non_training_flag(): void
    {
        $scenario = DemoFixtures::scenario(
            preset: DemoPreset::PaidFulfilling,
            processingStatus: 'fulfilling',
            paymentStatus: 'paid',
            invoice: DemoFixtures::invoice(isTraining: false, note: 'Пометка'),
            invoiceAvailable: false,
        );

        $meta = $this->service()->meta($scenario);

        $this->assertSame('paid', $meta->paymentStatus);
        $this->assertFalse($meta->isTraining);
        $this->assertSame('Пометка', $meta->note);
        $this->assertNull($meta->downloadUrl);
    }

    /**
     * @return array<string, array{DemoPreset, string}>
     */
    public static function availablePresetUrlProvider(): array
    {
        return [
            'partial unpaid' => [DemoPreset::PartialUnpaid, 'partial-unpaid'],
            'matching' => [DemoPreset::Matching, 'matching'],
            'offer ready unpaid' => [DemoPreset::OfferReadyUnpaid, 'offer-ready-unpaid'],
            'paid fulfilling' => [DemoPreset::PaidFulfilling, 'paid-fulfilling'],
        ];
    }

    #[DataProvider('availablePresetUrlProvider')]
    public function test_meta_download_url_uses_preset_value(DemoPreset $preset, string $value): void
    {
        $scenario = DemoFixtures::scenario(
            preset: $preset,
            invoiceAvailable: true,
        );

        [$service, $files] = $this->serviceWithFiles();
        $files->method('exists')->willReturn(true);

        $meta = $service->meta($scenario);

        $this->assertSame('/api/requests/current/invoice/download?demo='.$value, $meta->downloadUrl);
    }

    public function test_download_returns_pdf_descriptor_when_available(): void
    {
        $scenario = DemoFixtures::scenario(
            preset: DemoPreset::OfferReadyUnpaid,
            invoiceAvailable: true,
        );
        [$service, $files] = $this->serviceWithFiles();
        $files->expects($this->once())->method('exists')->willReturn(true);
        $files->expects($this->once())->method('absolutePath')->willReturn('/tmp/invoice-demo.pdf');

        $file = $service->download($scenario);

        $this->assertSame('/tmp/invoice-demo.pdf', $file->absolutePath);
        $this->assertSame('invoice-demo.pdf', $file->downloadFilename);
        $this->assertSame('application/pdf', $file->mimeType);
    }

    public function test_download_throws_with_scenario_reason_when_unavailable(): void
    {
        $reason = 'Счёт появится после подбора товаров. Сейчас компания ещё готовит предложение.';
        $scenario = DemoFixtures::scenario(
            preset: DemoPreset::Matching,
            invoiceAvailable: false,
            invoiceUnavailableReason: $reason,
        );
        [$service, $files] = $this->serviceWithFiles();
        $files->expects($this->never())->method('absolutePath');

        $this->expectException(InvoiceNotAvailableException::class);
        $this->expectExceptionMessage($reason);

        $service->download($scenario);
    }

    public function test_download_uses_fallback_reason_when_unavailable_reason_is_null(): void
    {
        $scenario = DemoFixtures::scenario(
            invoiceAvailable: false,
            invoiceUnavailableReason: null,
        );

        $this->expectException(InvoiceNotAvailableException::class);
        $this->expectExceptionMessage('Счёт для этого состояния ещё недоступен.');

        $this->service()->download($scenario);
    }

    public function test_download_keeps_empty_unavailable_reason_instead_of_fallback(): void
    {
        $scenario = DemoFixtures::scenario(
            invoiceAvailable: false,
            invoiceUnavailableReason: '',
        );

        try {
            $this->service()->download($scenario);
            $this->fail('Ожидалось InvoiceNotAvailableException.');
        } catch (InvoiceNotAvailableException $exception) {
            $this->assertSame('', $exception->getMessage());
        }
    }

    public function test_download_throws_when_scenario_allows_invoice_but_pdf_is_missing(): void
    {
        $scenario = DemoFixtures::scenario(
            preset: DemoPreset::OfferReadyUnpaid,
            invoiceAvailable: true,
        );
        [$service, $files] = $this->serviceWithFiles();
        $files->expects($this->once())->method('exists')->willReturn(false);
        $files->expects($this->never())->method('absolutePath');

        $this->expectException(InvoiceNotAvailableException::class);
        $this->expectExceptionMessage('Учебный файл счёта недоступен. Скачивание временно невозможно.');

        $service->download($scenario);
    }

    public function test_download_uses_invoice_filename_from_scenario(): void
    {
        $scenario = DemoFixtures::scenario(
            preset: DemoPreset::OfferReadyUnpaid,
            invoice: DemoFixtures::invoice(filename: 'schet-demo.pdf'),
            invoiceAvailable: true,
        );
        [$service, $files] = $this->serviceWithFiles();
        $files->method('exists')->willReturn(true);
        $files->method('absolutePath')->willReturn('/tmp/invoice-demo.pdf');

        $meta = $service->meta($scenario);
        $file = $service->download($scenario);

        $this->assertSame('schet-demo.pdf', $meta->filename);
        $this->assertSame($meta->filename, $file->downloadFilename);
        $this->assertSame('application/pdf', $file->mimeType);
    }

    private function service(): InvoiceService
    {
        return $this->serviceWithFiles()[0];
    }

    /**
     * @return array{InvoiceService, InvoiceFileRepositoryInterface&MockObject}
     */
    private function serviceWithFiles(): array
    {
        /** @var InvoiceFileRepositoryInterface&MockObject $files */
        $files = $this->createMock(InvoiceFileRepositoryInterface::class);

        return [new InvoiceService($files), $files];
    }
}
