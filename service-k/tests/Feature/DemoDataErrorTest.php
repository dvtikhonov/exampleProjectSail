<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Shared\Contracts\DemoOrderRepositoryInterface;
use App\Modules\Shared\Contracts\DemoScenarioResolverInterface;
use App\Modules\Shared\DTO\DemoAmountLimits;
use Tests\TestCase;

/**
 * Битый order.json отдаёт тот же JSON { message }, что и остальные ошибки учебных данных.
 */
final class DemoDataErrorTest extends TestCase
{
    private ?string $tempOrderPath = null;

    protected function tearDown(): void
    {
        if ($this->tempOrderPath !== null && is_file($this->tempOrderPath)) {
            unlink($this->tempOrderPath);
        }

        parent::tearDown();
    }

    public function test_negative_total_returns_demo_data_json_instead_of_laravel_500(): void
    {
        $this->bindOrderJson($this->orderPayload(['totalKopecks' => -1]));

        $response = $this->getJson('/api/requests/current');

        $response->assertStatus(500);
        $response->assertExactJson([
            'message' => 'В order.json указана отрицательная сумма.',
        ]);
    }

    public function test_negative_line_price_returns_demo_data_json_on_lines_route(): void
    {
        $payload = $this->orderPayload();
        $payload['items'][0]['unitPriceKopecks'] = -1;
        $this->bindOrderJson($payload);

        $response = $this->getJson('/api/requests/current/lines');

        $response->assertStatus(500);
        $response->assertExactJson([
            'message' => 'В order.json указана отрицательная сумма.',
        ]);
    }

    public function test_matching_preset_also_rejects_negative_total(): void
    {
        $this->bindOrderJson($this->orderPayload(['totalKopecks' => -1]));

        $response = $this->getJson('/api/requests/current?demo=matching');

        $response->assertStatus(500);
        $response->assertExactJson([
            'message' => 'В order.json указана отрицательная сумма.',
        ]);
    }

    public function test_missing_number_returns_demo_data_json(): void
    {
        $payload = $this->orderPayload();
        unset($payload['number']);
        $this->bindOrderJson($payload);

        $response = $this->getJson('/api/requests/current');

        $response->assertStatus(500);
        $response->assertExactJson([
            'message' => 'В order.json поле number должно быть непустой строкой.',
        ]);
    }

    public function test_total_mismatch_returns_demo_data_json(): void
    {
        $this->bindOrderJson($this->orderPayload(['totalKopecks' => 1]));

        $response = $this->getJson('/api/requests/current');

        $response->assertStatus(500);
        $response->assertExactJson([
            'message' => 'В order.json totalKopecks не совпадает с суммой подобранных позиций.',
        ]);
    }

    public function test_matched_line_total_mismatch_returns_demo_data_json(): void
    {
        $payload = $this->orderPayload();
        $payload['items'][0]['unitPriceKopecks'] = 1;
        $this->bindOrderJson($payload);

        $response = $this->getJson('/api/requests/current');

        $response->assertStatus(500);
        $response->assertExactJson([
            'message' => 'В order.json сумма строки подобранной позиции не совпадает с ценой и количеством.',
        ]);
    }

    public function test_matched_item_without_supplier_name_returns_demo_data_json(): void
    {
        $payload = $this->orderPayload();
        $payload['items'][0]['supplierName'] = null;
        $this->bindOrderJson($payload);

        $response = $this->getJson('/api/requests/current');

        $response->assertStatus(500);
        $response->assertExactJson([
            'message' => 'В order.json поле items.0.supplierName должно быть непустой строкой.',
        ]);
    }

    public function test_matched_item_without_supplier_sku_returns_demo_data_json(): void
    {
        $payload = $this->orderPayload();
        $payload['items'][0]['supplierSku'] = null;
        $this->bindOrderJson($payload);

        $response = $this->getJson('/api/requests/current');

        $response->assertStatus(500);
        $response->assertExactJson([
            'message' => 'В order.json поле items.0.supplierSku должно быть непустой строкой.',
        ]);
    }

    public function test_unknown_payment_status_returns_demo_data_json(): void
    {
        $this->bindOrderJson($this->orderPayload(['paymentStatus' => 'refunded']));

        $response = $this->getJson('/api/requests/current');

        $response->assertStatus(500);
        $response->assertExactJson([
            'message' => 'В order.json указан неизвестный статус оплаты.',
        ]);
    }

    public function test_duplicate_item_ids_return_demo_data_json(): void
    {
        $payload = $this->orderPayload();
        $payload['items'][] = $payload['items'][0];
        $payload['items'][1]['clientName'] = 'Тройник';
        $payload['processedCount'] = 2;
        $payload['totalCount'] = 2;
        $payload['totalKopecks'] = 3260800;
        $this->bindOrderJson($payload);

        $response = $this->getJson('/api/requests/current');

        $response->assertStatus(500);
        $response->assertExactJson([
            'message' => 'В order.json идентификаторы позиций должны быть уникальными.',
        ]);
    }

    public function test_unsafe_invoice_filename_returns_demo_data_json_on_meta_and_download(): void
    {
        $payload = $this->orderPayload();
        $payload['invoice']['filename'] = 'demo/invoice-demo.pdf';
        $this->bindOrderJson($payload);

        $message = 'В order.json поле invoice.filename должно быть безопасным именем файла.';

        $current = $this->getJson('/api/requests/current?demo=offer-ready-unpaid');
        $current->assertStatus(500);
        $current->assertExactJson(['message' => $message]);

        $meta = $this->getJson('/api/requests/current/invoice?demo=offer-ready-unpaid');
        $meta->assertStatus(500);
        $meta->assertExactJson(['message' => $message]);

        $download = $this->getJson('/api/requests/current/invoice/download?demo=offer-ready-unpaid');
        $download->assertStatus(500);
        $download->assertExactJson(['message' => $message]);
    }

    public function test_pending_quantity_above_maximum_returns_demo_data_json_on_offer_ready(): void
    {
        $payload = $this->orderPayload();
        $payload['items'][0]['status'] = 'pending';
        $payload['items'][0]['supplierName'] = null;
        $payload['items'][0]['supplierSku'] = null;
        $payload['items'][0]['unitPriceKopecks'] = null;
        $payload['items'][0]['lineTotalKopecks'] = null;
        $payload['items'][0]['shippingEta'] = null;
        $payload['items'][0]['quantity'] = DemoAmountLimits::MAX_QUANTITY + 1;
        $payload['processedCount'] = 0;
        $payload['totalKopecks'] = 0;
        $this->bindOrderJson($payload);

        $response = $this->getJson('/api/requests/current?demo=offer-ready-unpaid');

        $response->assertStatus(500);
        $response->assertExactJson([
            'message' => 'В order.json поле items.0.quantity превышает допустимый максимум.',
        ]);
    }

    public function test_kopecks_above_maximum_return_demo_data_json(): void
    {
        $this->bindOrderJson($this->orderPayload(['totalKopecks' => DemoAmountLimits::MAX_KOPECKS + 1]));

        $response = $this->getJson('/api/requests/current');

        $response->assertStatus(500);
        $response->assertExactJson([
            'message' => 'В order.json поле totalKopecks превышает допустимый максимум.',
        ]);
    }

    public function test_overlay_total_above_maximum_returns_demo_data_json_on_offer_ready(): void
    {
        $this->bindOrderJson($this->pendingOrderPayloadAboveOverlayCeiling());

        $message = 'В order.json поле totalKopecks превышает допустимый максимум.';

        $ready = $this->getJson('/api/requests/current?demo=offer-ready-unpaid');
        $ready->assertStatus(500);
        $ready->assertExactJson(['message' => $message]);

        $paid = $this->getJson('/api/requests/current?demo=paid-fulfilling');
        $paid->assertStatus(500);
        $paid->assertExactJson(['message' => $message]);

        $partial = $this->getJson('/api/requests/current?demo=partial-unpaid');
        $partial->assertOk();
        $partial->assertJsonPath('data.totals.matchedTotalKopecks', 0);
    }

    public function test_invoice_filename_with_control_character_returns_demo_data_json(): void
    {
        $payload = $this->orderPayload();
        $payload['invoice']['filename'] = "invoice-demo.pdf\n";
        $this->bindOrderJson($payload);

        $response = $this->getJson('/api/requests/current/invoice?demo=offer-ready-unpaid');

        $response->assertStatus(500);
        $response->assertExactJson([
            'message' => 'В order.json поле invoice.filename должно быть безопасным именем файла.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function orderPayload(array $overrides = []): array
    {
        $payload = [
            'number' => '853933',
            'paymentStatus' => 'unpaid',
            'processedCount' => 1,
            'totalCount' => 1,
            'currency' => 'RUB',
            'totalKopecks' => 1630400,
            'payer' => [
                'name' => 'ООО Учебный покупатель',
                'inn' => '0000000000',
                'kpp' => '000000000',
                'address' => 'Учебный адрес, дом 0',
                'email' => 'buyer@example.com',
                'isFictional' => true,
                'note' => 'Вымышленные учебные реквизиты.',
            ],
            'invoice' => [
                'number' => 'DEMO-853933',
                'filename' => 'invoice-demo.pdf',
                'isTraining' => true,
                'note' => 'Учебный счёт.',
            ],
            'items' => [
                [
                    'id' => 1,
                    'clientName' => 'Труба',
                    'supplierName' => 'Труба ПВХ',
                    'supplierSku' => 'DEMO-001',
                    'quantity' => 8,
                    'unit' => 'шт.',
                    'unitPriceKopecks' => 203800,
                    'lineTotalKopecks' => 1630400,
                    'shippingEta' => '2-3 рабочих дня после оплаты',
                    'status' => 'matched',
                ],
            ],
            'processingNote' => 'Учебная заявка.',
        ];

        return array_replace($payload, $overrides);
    }

    /**
     * Несколько pending-строк с количеством 100 000 проходят чтение JSON,
     * но итог пресетов offer-ready-unpaid / paid-fulfilling выходит за MAX_KOPECKS.
     *
     * @return array<string, mixed>
     */
    private function pendingOrderPayloadAboveOverlayCeiling(): array
    {
        $payload = $this->orderPayload();
        $items = [];

        for ($id = 1; $id <= 6; $id++) {
            $items[] = [
                'id' => $id,
                'clientName' => 'Позиция '.$id,
                'supplierName' => null,
                'supplierSku' => null,
                'quantity' => DemoAmountLimits::MAX_QUANTITY,
                'unit' => 'шт.',
                'unitPriceKopecks' => null,
                'lineTotalKopecks' => null,
                'shippingEta' => null,
                'status' => 'pending',
            ];
        }

        $payload['items'] = $items;
        $payload['processedCount'] = 0;
        $payload['totalCount'] = 6;
        $payload['totalKopecks'] = 0;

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
