<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Shared\Contracts\DemoOrderRepositoryInterface;
use App\Modules\Shared\Contracts\DemoScenarioResolverInterface;
use App\Modules\Shared\DTO\DemoOrderRecord;
use Tests\TestCase;

/**
 * Публичное API текущей заявки, pending-позиции, счёта и валидации demo.
 */
final class CurrentRequestApiTest extends TestCase
{
    private ?string $tempOrderPath = null;

    protected function tearDown(): void
    {
        if ($this->tempOrderPath !== null && is_file($this->tempOrderPath)) {
            unlink($this->tempOrderPath);
        }

        parent::tearDown();
    }

    public function test_current_request_returns_training_order_without_auth(): void
    {
        $response = $this->getJson('/api/requests/current');

        $response->assertOk();
        $response->assertJsonPath('data.number', '853933');
        $response->assertJsonPath('data.demo', 'partial-unpaid');
        $response->assertJsonPath('data.processingStatus', 'offer_partial');
        $response->assertJsonPath('data.processingStatusLabel', 'Предложение частично готово (90%)');
        $response->assertJsonPath('data.nextStep.summary', 'Подобрано 9 из 10 позиций. Итог ещё может измениться, пока не подобрана оставшаяся позиция.');
        $response->assertJsonPath('data.nextStep.buyerActionRequired', true);
        $response->assertJsonPath('data.nextStep.buyerActions', [
            ['code' => 'wait_matching', 'label' => 'Дождаться подбора оставшейся позиции'],
        ]);
        $response->assertJsonPath('data.timeline.2.status', 'offer_partial');
        $response->assertJsonPath('data.timeline.2.label', 'Предложение частично готово (90%)');
        $response->assertJsonPath('data.timeline.2.state', 'current');
        $response->assertJsonPath('data.paymentStatus', 'unpaid');
        $response->assertJsonPath('data.processedCount', 9);
        $response->assertJsonPath('data.totalCount', 10);
        $response->assertJsonPath('data.payer.name', 'ООО Учебный покупатель');
        $response->assertJsonPath('data.payer.inn', '0000000000');
        $response->assertJsonPath('data.totals.matchedTotalKopecks', 13178600);
        $response->assertJsonPath('data.totals.matchedTotalFormatted', '131 786,00 ₽');
        $response->assertJsonPath('data.lines.0.unitPriceFormatted', '2 038,00 ₽');
        $response->assertJsonPath('data.lines.0.lineTotalFormatted', '16 304,00 ₽');
        $response->assertJsonPath('data.totals.isPreliminary', true);
        $response->assertJsonPath('data.invoice.available', false);
        $response->assertJsonPath('data.invoice.number', 'DEMO-853933');
        $response->assertJsonPath('data.invoice.isTraining', true);

        $download = $this->getJson('/api/requests/current/invoice/download');
        $download->assertStatus(409);
    }

    public function test_pending_line_has_no_price_and_is_not_in_total(): void
    {
        $response = $this->getJson('/api/requests/current/lines');

        $response->assertOk();
        $response->assertJsonPath('data.lines.9.id', 10);
        $response->assertJsonPath('data.lines.9.clientName', 'Тройник DN160/110 45°');
        $response->assertJsonPath('data.lines.9.status', 'pending');
        $response->assertJsonPath('data.lines.9.statusLabel', 'Ожидает подбора');
        $response->assertJsonPath('data.lines.9.supplierName', null);
        $response->assertJsonPath('data.lines.9.unitPriceKopecks', null);
        $response->assertJsonPath('data.lines.9.lineTotalKopecks', null);
        $response->assertJsonPath('data.lines.9.unitPriceFormatted', null);
        $response->assertJsonPath('data.totals.matchedTotalKopecks', 13178600);
        $response->assertJsonPath('data.totals.processedCount', 9);
    }

    public function test_invoice_pdf_download_returns_training_file(): void
    {
        $meta = $this->getJson('/api/requests/current/invoice?demo=offer-ready-unpaid');
        $meta->assertOk();
        $meta->assertJsonPath('data.available', true);
        $meta->assertJsonPath('data.filename', 'invoice-demo.pdf');

        $download = $this->get('/api/requests/current/invoice/download?demo=offer-ready-unpaid');
        $download->assertOk();
        $download->assertHeader('content-type', 'application/pdf');
        $download->assertDownload('invoice-demo.pdf');
    }

    public function test_unknown_demo_preset_returns_422(): void
    {
        $response = $this->getJson('/api/requests/current?demo=unknown-preset');

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['demo']);
    }

    public function test_matching_preset_hides_invoice_and_keeps_payment_unpaid(): void
    {
        $response = $this->getJson('/api/requests/current?demo=matching');

        $response->assertOk();
        $response->assertJsonPath('data.processingStatus', 'matching');
        $response->assertJsonPath('data.paymentStatus', 'unpaid');
        $response->assertJsonPath('data.invoice.available', false);
        $response->assertJsonPath('data.processedCount', 0);
        $response->assertJsonPath('data.lines.0.status', 'pending');
        $response->assertJsonPath('data.lines.0.unitPriceKopecks', null);

        $download = $this->getJson('/api/requests/current/invoice/download?demo=matching');
        $download->assertStatus(409);
    }

    public function test_paid_fulfilling_preset_separates_payment_from_processing(): void
    {
        $response = $this->getJson('/api/requests/current?demo=paid-fulfilling');

        $response->assertOk();
        $response->assertJsonPath('data.processingStatus', 'fulfilling');
        $response->assertJsonPath('data.paymentStatus', 'paid');
        $response->assertJsonPath('data.invoice.available', false);
        $response->assertJsonPath('data.processedCount', 10);

        $download = $this->getJson('/api/requests/current/invoice/download?demo=paid-fulfilling');
        $download->assertStatus(409);
    }

    public function test_current_request_snapshot_reads_order_json_once(): void
    {
        $inner = $this->app->make(DemoOrderRepositoryInterface::class);
        $spy = new class($inner) implements DemoOrderRepositoryInterface
        {
            public int $reads = 0;

            public function __construct(
                private readonly DemoOrderRepositoryInterface $inner,
            ) {}

            public function getOrder(): DemoOrderRecord
            {
                $this->reads++;

                return $this->inner->getOrder();
            }
        };

        $this->app->instance(DemoOrderRepositoryInterface::class, $spy);
        $this->app->forgetInstance(DemoScenarioResolverInterface::class);

        $this->getJson('/api/requests/current')->assertOk();

        $this->assertSame(1, $spy->reads);
    }

    public function test_default_preset_follows_complete_order_json(): void
    {
        $payload = $this->trainingOrderPayload();
        $payload['processedCount'] = 10;
        $payload['totalKopecks'] = 13928600;
        $payload['items'][9] = [
            'id' => 10,
            'clientName' => 'Тройник DN160/110 45°',
            'supplierName' => 'Тройник ПВХ для наружной канализации DN160/110, 45°',
            'supplierSku' => 'DEMO-010',
            'quantity' => 4,
            'unit' => 'шт.',
            'unitPriceKopecks' => 187500,
            'lineTotalKopecks' => 750000,
            'shippingEta' => '5-7 рабочих дней после оплаты',
            'status' => 'matched',
        ];
        $this->bindOrderJson($payload);

        $response = $this->getJson('/api/requests/current');

        $response->assertOk();
        $response->assertJsonPath('data.demo', 'partial-unpaid');
        $response->assertJsonPath('data.processingStatus', 'offer_ready');
        $response->assertJsonPath('data.paymentStatus', 'unpaid');
        $response->assertJsonPath('data.processedCount', 10);
        $response->assertJsonPath('data.totalCount', 10);
        $response->assertJsonPath('data.totals.matchedTotalKopecks', 13928600);
        $response->assertJsonPath('data.totals.isPreliminary', false);
        $response->assertJsonPath('data.invoice.available', true);
        $response->assertJsonPath(
            'data.invoice.downloadUrl',
            '/api/requests/current/invoice/download?demo=partial-unpaid',
        );
        $response->assertJsonPath('data.nextStep.buyerActions', [
            ['code' => 'download_invoice', 'label' => 'Скачать счёт'],
            ['code' => 'pay_invoice', 'label' => 'Оплатить по счёту'],
        ]);

        $download = $this->get('/api/requests/current/invoice/download');
        $download->assertOk();
        $download->assertDownload('invoice-demo.pdf');
    }

    public function test_default_preset_follows_unmatched_order_json(): void
    {
        $payload = $this->trainingOrderPayload();
        $payload['processedCount'] = 0;
        $payload['totalKopecks'] = 0;
        foreach (array_keys($payload['items']) as $index) {
            $payload['items'][$index]['supplierName'] = null;
            $payload['items'][$index]['supplierSku'] = null;
            $payload['items'][$index]['unitPriceKopecks'] = null;
            $payload['items'][$index]['lineTotalKopecks'] = null;
            $payload['items'][$index]['shippingEta'] = null;
            $payload['items'][$index]['status'] = 'pending';
        }
        $this->bindOrderJson($payload);

        $response = $this->getJson('/api/requests/current');

        $response->assertOk();
        $response->assertJsonPath('data.demo', 'partial-unpaid');
        $response->assertJsonPath('data.processingStatus', 'matching');
        $response->assertJsonPath('data.processedCount', 0);
        $response->assertJsonPath('data.totals.matchedTotalFormatted', '—');
        $response->assertJsonPath('data.invoice.available', false);
        $response->assertJsonPath(
            'data.invoice.unavailableReason',
            'Счёт появится после подбора товаров. Сейчас компания ещё готовит предложение.',
        );
    }

    public function test_json_paid_status_does_not_override_demo_preset(): void
    {
        $payload = $this->trainingOrderPayload();
        $payload['paymentStatus'] = 'paid';
        $this->bindOrderJson($payload);

        $default = $this->getJson('/api/requests/current');
        $default->assertOk();
        $default->assertJsonPath('data.demo', 'partial-unpaid');
        $default->assertJsonPath('data.paymentStatus', 'unpaid');
        $default->assertJsonPath('data.paymentStatusLabel', 'Не оплачено');

        $paidPreset = $this->getJson('/api/requests/current?demo=paid-fulfilling');
        $paidPreset->assertOk();
        $paidPreset->assertJsonPath('data.paymentStatus', 'paid');
        $paidPreset->assertJsonPath('data.paymentStatusLabel', 'Оплачено');
    }

    /**
     * @return array<string, mixed>
     */
    private function trainingOrderPayload(): array
    {
        $payload = json_decode(
            (string) file_get_contents(storage_path('demo/order.json')),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $this->assertIsArray($payload);

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function bindOrderJson(array $payload): void
    {
        $path = tempnam(sys_get_temp_dir(), 'service-k-order-');
        $this->assertNotFalse($path);
        $this->tempOrderPath = $path;
        $this->assertNotFalse(file_put_contents($path, json_encode($payload, JSON_THROW_ON_ERROR)));

        config(['demo.order_json' => $path]);
        $this->app->forgetInstance(DemoOrderRepositoryInterface::class);
        $this->app->forgetInstance(DemoScenarioResolverInterface::class);
    }
}
