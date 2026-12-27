<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use App\Modules\Shared\DTO\DemoAmountLimits;
use App\Modules\Shared\Exceptions\DemoDataException;
use App\Modules\Shared\Repositories\JsonDemoOrderRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Чтение учебной заявки: типы, обязательные поля и сверка итогов с позициями.
 */
final class JsonDemoOrderRepositoryTest extends TestCase
{
    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        $this->tempFiles = [];

        parent::tearDown();
    }

    public function test_reads_training_order_from_storage(): void
    {
        $path = dirname(__DIR__, 3).'/storage/demo/order.json';
        $order = (new JsonDemoOrderRepository($path))->getOrder();

        $this->assertSame('853933', $order->number);
        $this->assertSame('unpaid', $order->paymentStatus);
        $this->assertSame(9, $order->processedCount);
        $this->assertSame(10, $order->totalCount);
        $this->assertSame(13178600, $order->totalKopecks);
        $this->assertCount(10, $order->items);
        $this->assertNull($order->items[9]->unitPriceKopecks);
        $this->assertNull($order->items[9]->lineTotalKopecks);
        $this->assertSame('Труба ПВХ Sinikon DN110×3,2 SN4, 3000 мм', $order->items[0]->supplierName);
        $this->assertSame('DEMO-001', $order->items[0]->supplierSku);
        $this->assertNull($order->items[9]->supplierName);
        $this->assertNull($order->items[9]->supplierSku);
    }

    public function test_reads_training_order_with_null_pending_prices(): void
    {
        $order = (new JsonDemoOrderRepository($this->writeOrder($this->validPayload())))->getOrder();

        $this->assertSame(1630400, $order->totalKopecks);
        $this->assertSame(203800, $order->items[0]->unitPriceKopecks);
        $this->assertSame(1630400, $order->items[0]->lineTotalKopecks);
        $this->assertSame('Труба ПВХ', $order->items[0]->supplierName);
        $this->assertSame('DEMO-001', $order->items[0]->supplierSku);
        $this->assertNull($order->items[1]->unitPriceKopecks);
        $this->assertNull($order->items[1]->lineTotalKopecks);
        $this->assertNull($order->items[1]->supplierName);
        $this->assertNull($order->items[1]->supplierSku);
    }

    public function test_quantity_and_kopecks_at_maximum_are_accepted(): void
    {
        $payload = $this->validPayload();
        $payload['items'][0]['quantity'] = DemoAmountLimits::MAX_QUANTITY;
        $payload['items'][0]['unitPriceKopecks'] = 1;
        $payload['items'][0]['lineTotalKopecks'] = DemoAmountLimits::MAX_QUANTITY;
        $payload['totalKopecks'] = DemoAmountLimits::MAX_QUANTITY;
        $payload['items'][1]['quantity'] = DemoAmountLimits::MAX_QUANTITY;

        $order = (new JsonDemoOrderRepository($this->writeOrder($payload)))->getOrder();

        $this->assertSame(DemoAmountLimits::MAX_QUANTITY, $order->items[0]->quantity);
        $this->assertSame(DemoAmountLimits::MAX_QUANTITY, $order->items[0]->lineTotalKopecks);
        $this->assertSame(DemoAmountLimits::MAX_QUANTITY, $order->items[1]->quantity);
        $this->assertSame(DemoAmountLimits::MAX_QUANTITY, $order->totalKopecks);
    }

    public function test_kopecks_at_maximum_are_accepted(): void
    {
        $payload = $this->validPayload();
        $payload['items'][0]['quantity'] = 1;
        $payload['items'][0]['unitPriceKopecks'] = DemoAmountLimits::MAX_KOPECKS;
        $payload['items'][0]['lineTotalKopecks'] = DemoAmountLimits::MAX_KOPECKS;
        $payload['totalKopecks'] = DemoAmountLimits::MAX_KOPECKS;

        $order = (new JsonDemoOrderRepository($this->writeOrder($payload)))->getOrder();

        $this->assertSame(DemoAmountLimits::MAX_KOPECKS, $order->items[0]->unitPriceKopecks);
        $this->assertSame(DemoAmountLimits::MAX_KOPECKS, $order->totalKopecks);
    }

    public function test_quantity_above_maximum_is_rejected_as_demo_data(): void
    {
        $payload = $this->validPayload();
        $payload['items'][1]['quantity'] = DemoAmountLimits::MAX_QUANTITY + 1;

        $repository = new JsonDemoOrderRepository($this->writeOrder($payload));

        $this->expectException(DemoDataException::class);
        $this->expectExceptionMessage('В order.json поле items.1.quantity превышает допустимый максимум.');

        $repository->getOrder();
    }

    /**
     * @return array<string, array{callable(array<string, mixed>): array<string, mixed>, string}>
     */
    public static function kopecksAboveMaximumProvider(): array
    {
        return [
            'total' => [static function (array $payload): array {
                $payload['totalKopecks'] = DemoAmountLimits::MAX_KOPECKS + 1;

                return $payload;
            }, 'В order.json поле totalKopecks превышает допустимый максимум.'],
            'unit price' => [static function (array $payload): array {
                $payload['items'][0]['unitPriceKopecks'] = DemoAmountLimits::MAX_KOPECKS + 1;

                return $payload;
            }, 'В order.json поле items.0.unitPriceKopecks превышает допустимый максимум.'],
            'line total' => [static function (array $payload): array {
                $payload['items'][0]['lineTotalKopecks'] = DemoAmountLimits::MAX_KOPECKS + 1;

                return $payload;
            }, 'В order.json поле items.0.lineTotalKopecks превышает допустимый максимум.'],
        ];
    }

    /**
     * @param  callable(array<string, mixed>): array<string, mixed>  $mutate
     */
    #[DataProvider('kopecksAboveMaximumProvider')]
    public function test_kopecks_above_maximum_are_rejected_as_demo_data(callable $mutate, string $message): void
    {
        $repository = new JsonDemoOrderRepository($this->writeOrder($mutate($this->validPayload())));

        $this->expectException(DemoDataException::class);
        $this->expectExceptionMessage($message);

        $repository->getOrder();
    }

    public function test_zero_kopecks_are_accepted(): void
    {
        $payload = $this->validPayload();
        $payload['totalKopecks'] = 0;
        $payload['items'][0]['unitPriceKopecks'] = 0;
        $payload['items'][0]['lineTotalKopecks'] = 0;

        $order = (new JsonDemoOrderRepository($this->writeOrder($payload)))->getOrder();

        $this->assertSame(0, $order->totalKopecks);
        $this->assertSame(0, $order->items[0]->unitPriceKopecks);
        $this->assertSame(0, $order->items[0]->lineTotalKopecks);
    }

    public function test_paid_payment_status_is_accepted_in_snapshot(): void
    {
        $payload = $this->validPayload();
        $payload['paymentStatus'] = 'paid';

        $order = (new JsonDemoOrderRepository($this->writeOrder($payload)))->getOrder();

        $this->assertSame('paid', $order->paymentStatus);
    }

    public function test_safe_invoice_filename_basename_is_accepted(): void
    {
        $payload = $this->validPayload();
        $payload['invoice']['filename'] = 'schet-demo.pdf';

        $order = (new JsonDemoOrderRepository($this->writeOrder($payload)))->getOrder();

        $this->assertSame('schet-demo.pdf', $order->invoice->filename);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsafeInvoiceFilenameProvider(): array
    {
        return [
            'unix path' => ['demo/invoice-demo.pdf'],
            'windows path' => ['demo\\invoice-demo.pdf'],
            'leading slash' => ['/invoice-demo.pdf'],
            'parent directory' => ['../invoice-demo.pdf'],
            'dot' => ['.'],
            'dot dot' => ['..'],
            'newline' => ["invoice-demo.pdf\n"],
            'tab' => ["invoice\tdemo.pdf"],
            'null byte' => ["invoice-demo.pdf\0"],
            'delete control' => ["invoice-demo.pdf\x7F"],
        ];
    }

    #[DataProvider('unsafeInvoiceFilenameProvider')]
    public function test_unsafe_invoice_filename_is_rejected_as_demo_data(string $filename): void
    {
        $payload = $this->validPayload();
        $payload['invoice']['filename'] = $filename;

        $repository = new JsonDemoOrderRepository($this->writeOrder($payload));

        $this->expectException(DemoDataException::class);
        $this->expectExceptionMessage('В order.json поле invoice.filename должно быть безопасным именем файла.');

        $repository->getOrder();
    }

    /**
     * @return array<string, array{callable(array<string, mixed>): array<string, mixed>}>
     */
    public static function negativeAmountProvider(): array
    {
        return [
            'negative total' => [static function (array $payload): array {
                $payload['totalKopecks'] = -1;

                return $payload;
            }],
            'negative unit price' => [static function (array $payload): array {
                $payload['items'][0]['unitPriceKopecks'] = -1;

                return $payload;
            }],
            'negative line total' => [static function (array $payload): array {
                $payload['items'][0]['lineTotalKopecks'] = -8;

                return $payload;
            }],
        ];
    }

    /**
     * @param  callable(array<string, mixed>): array<string, mixed>  $mutate
     */
    #[DataProvider('negativeAmountProvider')]
    public function test_negative_kopecks_are_rejected_as_demo_data(callable $mutate): void
    {
        $repository = new JsonDemoOrderRepository($this->writeOrder($mutate($this->validPayload())));

        $this->expectException(DemoDataException::class);
        $this->expectExceptionMessage('В order.json указана отрицательная сумма.');

        $repository->getOrder();
    }

    /**
     * @return array<string, array{callable(array<string, mixed>): array<string, mixed>, string}>
     */
    public static function invalidPayloadProvider(): array
    {
        return [
            'missing number' => [static function (array $payload): array {
                unset($payload['number']);

                return $payload;
            }, 'В order.json поле number должно быть непустой строкой.'],
            'numeric number' => [static function (array $payload): array {
                $payload['number'] = 853933;

                return $payload;
            }, 'В order.json поле number должно быть непустой строкой.'],
            'string processed count' => [static function (array $payload): array {
                $payload['processedCount'] = '12abc';

                return $payload;
            }, 'В order.json поле processedCount должно быть целым числом.'],
            'string quantity' => [static function (array $payload): array {
                $payload['items'][0]['quantity'] = '8';

                return $payload;
            }, 'В order.json поле items.0.quantity должно быть целым числом.'],
            'bool as int' => [static function (array $payload): array {
                $payload['payer']['isFictional'] = 1;

                return $payload;
            }, 'В order.json поле payer.isFictional должно быть логическим значением.'],
            'empty items' => [static function (array $payload): array {
                $payload['items'] = [];
                $payload['processedCount'] = 0;
                $payload['totalCount'] = 0;
                $payload['totalKopecks'] = 0;

                return $payload;
            }, 'В order.json должен быть непустой список позиций.'],
            'total count mismatch' => [static function (array $payload): array {
                $payload['totalCount'] = 3;

                return $payload;
            }, 'В order.json totalCount не совпадает с числом позиций.'],
            'processed count mismatch' => [static function (array $payload): array {
                $payload['processedCount'] = 2;

                return $payload;
            }, 'В order.json processedCount не совпадает с числом подобранных позиций.'],
            'total kopecks mismatch' => [static function (array $payload): array {
                $payload['totalKopecks'] = 13178600;

                return $payload;
            }, 'В order.json totalKopecks не совпадает с суммой подобранных позиций.'],
            'matched item without price' => [static function (array $payload): array {
                $payload['items'][0]['unitPriceKopecks'] = null;
                $payload['items'][0]['lineTotalKopecks'] = null;

                return $payload;
            }, 'В order.json у подобранной позиции нет цены или суммы строки.'],
            'matched line total mismatch' => [static function (array $payload): array {
                $payload['items'][0]['unitPriceKopecks'] = 1;

                return $payload;
            }, 'В order.json сумма строки подобранной позиции не совпадает с ценой и количеством.'],
            'matched item without supplier name' => [static function (array $payload): array {
                $payload['items'][0]['supplierName'] = null;

                return $payload;
            }, 'В order.json поле items.0.supplierName должно быть непустой строкой.'],
            'matched item with empty supplier name' => [static function (array $payload): array {
                $payload['items'][0]['supplierName'] = '';

                return $payload;
            }, 'В order.json поле items.0.supplierName должно быть непустой строкой.'],
            'matched item without supplier sku' => [static function (array $payload): array {
                $payload['items'][0]['supplierSku'] = null;

                return $payload;
            }, 'В order.json поле items.0.supplierSku должно быть непустой строкой.'],
            'matched item with empty supplier sku' => [static function (array $payload): array {
                $payload['items'][0]['supplierSku'] = '';

                return $payload;
            }, 'В order.json поле items.0.supplierSku должно быть непустой строкой.'],
            'zero item id' => [static function (array $payload): array {
                $payload['items'][0]['id'] = 0;

                return $payload;
            }, 'В order.json поле items.0.id должно быть положительным целым числом.'],
            'negative item id' => [static function (array $payload): array {
                $payload['items'][1]['id'] = -3;

                return $payload;
            }, 'В order.json поле items.1.id должно быть положительным целым числом.'],
            'duplicate item ids' => [static function (array $payload): array {
                $payload['items'][1]['id'] = 1;

                return $payload;
            }, 'В order.json идентификаторы позиций должны быть уникальными.'],
            'unknown payment status' => [static function (array $payload): array {
                $payload['paymentStatus'] = 'refunded';

                return $payload;
            }, 'В order.json указан неизвестный статус оплаты.'],
            'missing payment status' => [static function (array $payload): array {
                unset($payload['paymentStatus']);

                return $payload;
            }, 'В order.json поле paymentStatus должно быть непустой строкой.'],
        ];
    }

    /**
     * @param  callable(array<string, mixed>): array<string, mixed>  $mutate
     */
    #[DataProvider('invalidPayloadProvider')]
    public function test_incomplete_or_mistyped_payload_is_rejected(callable $mutate, string $message): void
    {
        $repository = new JsonDemoOrderRepository($this->writeOrder($mutate($this->validPayload())));

        $this->expectException(DemoDataException::class);
        $this->expectExceptionMessage($message);

        $repository->getOrder();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function writeOrder(array $payload): string
    {
        $path = tempnam(sys_get_temp_dir(), 'service-k-order-');
        $this->assertNotFalse($path);
        $this->tempFiles[] = $path;

        $encoded = json_encode($payload, JSON_THROW_ON_ERROR);
        $this->assertNotFalse(file_put_contents($path, $encoded));

        return $path;
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(): array
    {
        return [
            'number' => '853933',
            'paymentStatus' => 'unpaid',
            'processedCount' => 1,
            'totalCount' => 2,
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
                [
                    'id' => 10,
                    'clientName' => 'Тройник',
                    'supplierName' => null,
                    'supplierSku' => null,
                    'quantity' => 4,
                    'unit' => 'шт.',
                    'unitPriceKopecks' => null,
                    'lineTotalKopecks' => null,
                    'shippingEta' => null,
                    'status' => 'pending',
                ],
            ],
            'processingNote' => 'Учебная заявка.',
        ];
    }
}
