<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Shared\Contracts\DemoOrderRepositoryInterface;
use App\Modules\Shared\Contracts\DemoScenarioResolverInterface;
use App\Modules\Shared\Contracts\InvoiceFileRepositoryInterface;
use App\Modules\Shared\Exceptions\InvoiceNotAvailableException;
use Illuminate\Support\Facades\Exceptions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * GET /api/requests/current/invoice и download: мета, PDF, 409 и пресеты.
 */
final class InvoiceRoutesTest extends TestCase
{
    private ?string $tempOrderPath = null;

    protected function tearDown(): void
    {
        if ($this->tempOrderPath !== null && is_file($this->tempOrderPath)) {
            unlink($this->tempOrderPath);
        }

        parent::tearDown();
    }

    public function test_default_invoice_meta_is_unavailable_training_bill(): void
    {
        $response = $this->getJson('/api/requests/current/invoice');

        $response->assertOk();
        $response->assertJsonPath('data.demo', 'partial-unpaid');
        $response->assertJsonPath('data.requestNumber', '853933');
        $response->assertJsonPath('data.available', false);
        $response->assertJsonPath(
            'data.unavailableReason',
            'Счёт появится после подбора оставшейся позиции. Сейчас предложение готово частично.',
        );
        $response->assertJsonPath('data.number', 'DEMO-853933');
        $response->assertJsonPath('data.filename', 'invoice-demo.pdf');
        $response->assertJsonPath('data.isTraining', true);
        $response->assertJsonPath('data.downloadUrl', null);
        $response->assertJsonPath('data.paymentStatus', 'unpaid');
        $response->assertJsonPath('data.note', 'Учебный счёт. Не для реальных платежей.');
    }

    public function test_invoice_meta_structure(): void
    {
        $response = $this->getJson('/api/requests/current/invoice');

        $response->assertOk();
        $response->assertJsonStructure([
            'data' => [
                'demo',
                'requestNumber',
                'available',
                'unavailableReason',
                'number',
                'filename',
                'isTraining',
                'note',
                'downloadUrl',
                'paymentStatus',
            ],
        ]);
    }

    public function test_matching_invoice_meta_explains_why_bill_is_hidden(): void
    {
        $response = $this->getJson('/api/requests/current/invoice?demo=matching');

        $response->assertOk();
        $response->assertJsonPath('data.available', false);
        $response->assertJsonPath(
            'data.unavailableReason',
            'Счёт появится после подбора товаров. Сейчас компания ещё готовит предложение.',
        );
        $response->assertJsonPath('data.downloadUrl', null);
        $response->assertJsonPath('data.paymentStatus', 'unpaid');
    }

    public function test_offer_ready_unpaid_invoice_is_available_with_download_url(): void
    {
        $response = $this->getJson('/api/requests/current/invoice?demo=offer-ready-unpaid');

        $response->assertOk();
        $response->assertJsonPath('data.demo', 'offer-ready-unpaid');
        $response->assertJsonPath('data.available', true);
        $response->assertJsonPath('data.unavailableReason', null);
        $response->assertJsonPath(
            'data.downloadUrl',
            '/api/requests/current/invoice/download?demo=offer-ready-unpaid',
        );
        $response->assertJsonPath('data.paymentStatus', 'unpaid');
        $response->assertJsonPath('data.isTraining', true);
    }

    public function test_missing_pdf_makes_offer_ready_invoice_unavailable_and_download_returns_409(): void
    {
        $this->bindMissingInvoicePdf();

        $current = $this->getJson('/api/requests/current?demo=offer-ready-unpaid');
        $current->assertOk();
        $current->assertJsonPath('data.invoice.available', false);
        $current->assertJsonPath(
            'data.invoice.unavailableReason',
            'Учебный файл счёта недоступен. Скачивание временно невозможно.',
        );
        $current->assertJsonPath('data.invoice.downloadUrl', null);

        $meta = $this->getJson('/api/requests/current/invoice?demo=offer-ready-unpaid');
        $meta->assertOk();
        $meta->assertJsonPath('data.available', false);
        $meta->assertJsonPath(
            'data.unavailableReason',
            'Учебный файл счёта недоступен. Скачивание временно невозможно.',
        );
        $meta->assertJsonPath('data.downloadUrl', null);

        $download = $this->getJson('/api/requests/current/invoice/download?demo=offer-ready-unpaid');
        $download->assertStatus(409);
        $download->assertExactJson([
            'message' => 'Учебный файл счёта недоступен. Скачивание временно невозможно.',
        ]);
    }

    public function test_paid_fulfilling_invoice_meta_is_unavailable_after_payment(): void
    {
        $response = $this->getJson('/api/requests/current/invoice?demo=paid-fulfilling');

        $response->assertOk();
        $response->assertJsonPath('data.available', false);
        $response->assertJsonPath(
            'data.unavailableReason',
            'Заявка уже оплачена, скачивать счёт не нужно. Компания готовит отгрузку.',
        );
        $response->assertJsonPath('data.downloadUrl', null);
        $response->assertJsonPath('data.paymentStatus', 'paid');
    }

    public function test_default_download_returns_409_with_preset_reason(): void
    {
        $response = $this->getJson('/api/requests/current/invoice/download');

        $response->assertStatus(409);
        $response->assertExactJson([
            'message' => 'Счёт появится после подбора оставшейся позиции. Сейчас предложение готово частично.',
        ]);
    }

    public function test_matching_download_returns_409_with_preset_reason(): void
    {
        $response = $this->getJson('/api/requests/current/invoice/download?demo=matching');

        $response->assertStatus(409);
        $response->assertJsonPath(
            'message',
            'Счёт появится после подбора товаров. Сейчас компания ещё готовит предложение.',
        );
    }

    public function test_partial_unpaid_download_returns_409(): void
    {
        $response = $this->getJson('/api/requests/current/invoice/download?demo=partial-unpaid');

        $response->assertStatus(409);
        $response->assertJsonPath(
            'message',
            'Счёт появится после подбора оставшейся позиции. Сейчас предложение готово частично.',
        );
    }

    public function test_paid_fulfilling_download_returns_409(): void
    {
        $response = $this->getJson('/api/requests/current/invoice/download?demo=paid-fulfilling');

        $response->assertStatus(409);
        $response->assertJsonPath(
            'message',
            'Заявка уже оплачена, скачивать счёт не нужно. Компания готовит отгрузку.',
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unavailableDownloadPresetProvider(): array
    {
        return [
            'matching' => ['matching'],
            'paid-fulfilling' => ['paid-fulfilling'],
        ];
    }

    #[DataProvider('unavailableDownloadPresetProvider')]
    public function test_unavailable_invoice_download_is_not_reported(string $preset): void
    {
        Exceptions::fake();

        $response = $this->getJson('/api/requests/current/invoice/download?demo='.$preset);

        $response->assertStatus(409);
        Exceptions::assertNotReported(InvoiceNotAvailableException::class);
    }

    public function test_offer_ready_unpaid_download_returns_training_pdf(): void
    {
        $response = $this->get('/api/requests/current/invoice/download?demo=offer-ready-unpaid');

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $response->assertDownload('invoice-demo.pdf');

        $content = $response->streamedContent();
        if ($content === '') {
            $content = (string) $response->getContent();
        }

        $this->assertStringStartsWith('%PDF', $content);
        $this->assertGreaterThan(1000, strlen($content));
    }

    public function test_meta_and_download_use_filename_from_order_json(): void
    {
        $payload = json_decode(
            (string) file_get_contents(storage_path('demo/order.json')),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $this->assertIsArray($payload);
        $payload['invoice']['filename'] = 'schet-demo.pdf';
        $this->bindOrderJson($payload);

        $meta = $this->getJson('/api/requests/current/invoice?demo=offer-ready-unpaid');
        $meta->assertOk();
        $meta->assertJsonPath('data.filename', 'schet-demo.pdf');

        $download = $this->get('/api/requests/current/invoice/download?demo=offer-ready-unpaid');
        $download->assertOk();
        $download->assertDownload('schet-demo.pdf');
    }

    public function test_download_json_accept_still_returns_pdf_when_available(): void
    {
        $response = $this->get('/api/requests/current/invoice/download?demo=offer-ready-unpaid', [
            'Accept' => 'application/json',
        ]);

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invoiceRouteProvider(): array
    {
        return [
            'meta' => ['/api/requests/current/invoice'],
            'download' => ['/api/requests/current/invoice/download'],
        ];
    }

    #[DataProvider('invoiceRouteProvider')]
    public function test_invoice_routes_accept_head(string $path): void
    {
        $response = $this->head($path);

        if ($path === '/api/requests/current/invoice/download') {
            $response->assertStatus(409);

            return;
        }

        $response->assertOk();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invoiceRouteAndMethodProvider(): array
    {
        $cases = [];

        foreach (self::invoiceRouteProvider() as $routeName => [$path]) {
            foreach (['post', 'put', 'patch', 'delete'] as $method) {
                $cases[$routeName.' '.$method] = [$path, $method];
            }
        }

        return $cases;
    }

    #[DataProvider('invoiceRouteAndMethodProvider')]
    public function test_invoice_routes_reject_mutating_methods(string $path, string $method): void
    {
        $this->json($method, $path)->assertStatus(405);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function bindOrderJson(array $payload): void
    {
        $path = tempnam(sys_get_temp_dir(), 'service-k-invoice-');
        $this->assertNotFalse($path);
        $this->tempOrderPath = $path;
        $this->assertNotFalse(file_put_contents($path, json_encode($payload, JSON_THROW_ON_ERROR)));

        config(['demo.order_json' => $path]);
        $this->app->forgetInstance(DemoOrderRepositoryInterface::class);
        $this->app->forgetInstance(DemoScenarioResolverInterface::class);
    }

    /**
     * Подменяет путь учебного PDF на отсутствующий файл.
     */
    private function bindMissingInvoicePdf(): void
    {
        config([
            'demo.invoice_pdf' => sys_get_temp_dir().'/service-k-missing-invoice-'.uniqid('', true).'.pdf',
        ]);
        $this->app->forgetInstance(InvoiceFileRepositoryInterface::class);
    }
}
