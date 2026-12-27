<?php

declare(strict_types=1);

namespace App\Modules\Shared\Repositories;

use App\Modules\Shared\Contracts\DemoOrderRepositoryInterface;
use App\Modules\Shared\DTO\DemoAmountLimits;
use App\Modules\Shared\DTO\DemoItemRecord;
use App\Modules\Shared\DTO\DemoOrderRecord;
use App\Modules\Shared\DTO\InvoiceRecord;
use App\Modules\Shared\DTO\PayerRecord;
use App\Modules\Shared\Enums\Currency;
use App\Modules\Shared\Exceptions\DemoDataException;

/**
 * Читает учебную заявку из JSON-файла. Контроллер к файлу не обращается.
 *
 * Поля обязательны и типизированы: мягкое приведение скрыло бы битый снимок.
 */
final class JsonDemoOrderRepository implements DemoOrderRepositoryInterface
{
    private const ITEM_STATUS_MATCHED = 'matched';

    private const ITEM_STATUS_PENDING = 'pending';

    private const PAYMENT_STATUS_UNPAID = 'unpaid';

    private const PAYMENT_STATUS_PAID = 'paid';

    public function __construct(
        private readonly string $orderJsonPath,
    ) {}

    /**
     * {@inheritdoc}
     */
    public function getOrder(): DemoOrderRecord
    {
        if (! is_readable($this->orderJsonPath)) {
            throw new DemoDataException('Учебный файл order.json недоступен.');
        }

        $raw = file_get_contents($this->orderJsonPath);
        if ($raw === false) {
            throw new DemoDataException('Не удалось прочитать order.json.');
        }

        try {
            /** @var mixed $decoded */
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new DemoDataException('order.json содержит некорректный JSON.', 0, $exception);
        }

        if (! is_array($decoded) || array_is_list($decoded)) {
            throw new DemoDataException('order.json должен содержать объект заявки.');
        }

        return $this->mapOrder($decoded);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function mapOrder(array $payload): DemoOrderRecord
    {
        $payer = $this->requiredObject($payload, 'payer');
        $invoice = $this->requiredObject($payload, 'invoice');
        $items = $this->requiredItemList($payload);

        $currencyValue = $this->requiredString($payload, 'currency', 'currency');
        $currency = Currency::tryFrom($currencyValue);
        if ($currency === null) {
            throw new DemoDataException('В order.json указана неподдерживаемая валюта.');
        }

        $paymentStatus = $this->requiredPaymentStatus($payload);

        $mappedItems = [];
        $seenIds = [];
        foreach ($items as $index => $item) {
            if (! is_array($item) || array_is_list($item)) {
                throw new DemoDataException('Позиция order.json должна быть объектом.');
            }

            $mappedItem = $this->mapItem($item, $index);
            if (isset($seenIds[$mappedItem->id])) {
                throw new DemoDataException('В order.json идентификаторы позиций должны быть уникальными.');
            }

            $seenIds[$mappedItem->id] = true;
            $mappedItems[] = $mappedItem;
        }

        $order = new DemoOrderRecord(
            number: $this->requiredString($payload, 'number', 'number'),
            paymentStatus: $paymentStatus,
            processedCount: $this->requiredNonNegativeCount($payload, 'processedCount', 'processedCount'),
            totalCount: $this->requiredNonNegativeCount($payload, 'totalCount', 'totalCount'),
            currency: $currency,
            totalKopecks: $this->requiredNonNegativeKopecks($payload, 'totalKopecks', 'totalKopecks'),
            payer: $this->mapPayer($payer),
            invoice: $this->mapInvoice($invoice),
            items: $mappedItems,
            processingNote: $this->requiredString($payload, 'processingNote', 'processingNote'),
        );

        $this->assertTotalsMatchItems($order);

        return $order;
    }

    /**
     * @param  array<string, mixed>  $payer
     */
    private function mapPayer(array $payer): PayerRecord
    {
        return new PayerRecord(
            name: $this->requiredString($payer, 'name', 'payer.name'),
            inn: $this->requiredString($payer, 'inn', 'payer.inn'),
            kpp: $this->requiredString($payer, 'kpp', 'payer.kpp'),
            address: $this->requiredString($payer, 'address', 'payer.address'),
            email: $this->requiredString($payer, 'email', 'payer.email'),
            isFictional: $this->requiredBool($payer, 'isFictional', 'payer.isFictional'),
            note: $this->requiredString($payer, 'note', 'payer.note'),
        );
    }

    /**
     * @param  array<string, mixed>  $invoice
     */
    private function mapInvoice(array $invoice): InvoiceRecord
    {
        return new InvoiceRecord(
            number: $this->requiredString($invoice, 'number', 'invoice.number'),
            filename: $this->requiredInvoiceFilename($invoice),
            isTraining: $this->requiredBool($invoice, 'isTraining', 'invoice.isTraining'),
            note: $this->requiredString($invoice, 'note', 'invoice.note'),
        );
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function mapItem(array $item, int $index): DemoItemRecord
    {
        $path = 'items.'.$index;
        $status = $this->requiredString($item, 'status', $path.'.status');
        if ($status !== self::ITEM_STATUS_MATCHED && $status !== self::ITEM_STATUS_PENDING) {
            throw new DemoDataException('В order.json указан неизвестный статус позиции.');
        }

        $quantity = $this->requiredQuantity($item, 'quantity', $path.'.quantity');
        $unitPriceKopecks = $this->nullableNonNegativeKopecks($item, 'unitPriceKopecks', $path.'.unitPriceKopecks');
        $lineTotalKopecks = $this->nullableNonNegativeKopecks($item, 'lineTotalKopecks', $path.'.lineTotalKopecks');
        $isMatched = $status === self::ITEM_STATUS_MATCHED;
        $supplierName = $isMatched
            ? $this->requiredString($item, 'supplierName', $path.'.supplierName')
            : $this->nullableString($item, 'supplierName', $path.'.supplierName');
        $supplierSku = $isMatched
            ? $this->requiredString($item, 'supplierSku', $path.'.supplierSku')
            : $this->nullableString($item, 'supplierSku', $path.'.supplierSku');

        if ($isMatched) {
            if ($unitPriceKopecks === null || $lineTotalKopecks === null) {
                throw new DemoDataException('В order.json у подобранной позиции нет цены или суммы строки.');
            }

            $expectedLineTotal = DemoAmountLimits::lineTotalKopecks($unitPriceKopecks, $quantity);
            if ($expectedLineTotal !== $lineTotalKopecks) {
                throw new DemoDataException('В order.json сумма строки подобранной позиции не совпадает с ценой и количеством.');
            }
        }

        return new DemoItemRecord(
            id: $this->requiredPositiveInt($item, 'id', $path.'.id'),
            clientName: $this->requiredString($item, 'clientName', $path.'.clientName'),
            supplierName: $supplierName,
            supplierSku: $supplierSku,
            quantity: $quantity,
            unit: $this->requiredString($item, 'unit', $path.'.unit'),
            unitPriceKopecks: $unitPriceKopecks,
            lineTotalKopecks: $lineTotalKopecks,
            shippingEta: $this->nullableString($item, 'shippingEta', $path.'.shippingEta'),
            status: $status,
        );
    }

    /**
     * Сверяет шапку заявки с позициями, чтобы экран не показал согласованный, но неверный снимок.
     *
     * @throws DemoDataException
     */
    private function assertTotalsMatchItems(DemoOrderRecord $order): void
    {
        $itemCount = count($order->items);
        if ($order->totalCount !== $itemCount) {
            throw new DemoDataException('В order.json totalCount не совпадает с числом позиций.');
        }

        $matchedCount = 0;
        $matchedSum = 0;

        foreach ($order->items as $item) {
            if ($item->status !== self::ITEM_STATUS_MATCHED) {
                continue;
            }

            $matchedCount++;
            $matchedSum += $item->lineTotalKopecks ?? 0;
        }

        if ($order->processedCount !== $matchedCount) {
            throw new DemoDataException('В order.json processedCount не совпадает с числом подобранных позиций.');
        }

        if ($order->totalKopecks !== $matchedSum) {
            throw new DemoDataException('В order.json totalKopecks не совпадает с суммой подобранных позиций.');
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<mixed>
     */
    private function requiredItemList(array $payload): array
    {
        if (! array_key_exists('items', $payload) || ! is_array($payload['items']) || ! array_is_list($payload['items'])) {
            throw new DemoDataException('В order.json нет плательщика, счёта или позиций.');
        }

        if ($payload['items'] === []) {
            throw new DemoDataException('В order.json должен быть непустой список позиций.');
        }

        return $payload['items'];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function requiredObject(array $payload, string $key): array
    {
        if (! array_key_exists($key, $payload) || ! is_array($payload[$key]) || array_is_list($payload[$key])) {
            throw new DemoDataException('В order.json нет плательщика, счёта или позиций.');
        }

        /** @var array<string, mixed> $value */
        $value = $payload[$key];

        return $value;
    }

    /**
     * Поле снимка проверяется, но экран оплаты задаёт демо-пресет, а не JSON.
     *
     * @param  array<string, mixed>  $payload
     */
    private function requiredPaymentStatus(array $payload): string
    {
        $status = $this->requiredString($payload, 'paymentStatus', 'paymentStatus');
        if ($status !== self::PAYMENT_STATUS_UNPAID && $status !== self::PAYMENT_STATUS_PAID) {
            throw new DemoDataException('В order.json указан неизвестный статус оплаты.');
        }

        return $status;
    }

    /**
     * Имя скачиваемого PDF должно быть basename: иначе Content-Disposition падает уже после меты.
     *
     * @param  array<string, mixed>  $invoice
     */
    private function requiredInvoiceFilename(array $invoice): string
    {
        $filename = $this->requiredString($invoice, 'filename', 'invoice.filename');
        if (! $this->isSafeInvoiceFilename($filename)) {
            throw new DemoDataException('В order.json поле invoice.filename должно быть безопасным именем файла.');
        }

        return $filename;
    }

    /**
     * Принимает только имя файла без пути, слэшей и управляющих символов.
     */
    private function isSafeInvoiceFilename(string $filename): bool
    {
        if ($filename === '.' || $filename === '..') {
            return false;
        }

        if ($filename !== basename($filename)) {
            return false;
        }

        if (str_contains($filename, '/') || str_contains($filename, '\\')) {
            return false;
        }

        return preg_match('/\p{Cc}/u', $filename) === 0;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function requiredString(array $payload, string $key, string $path): string
    {
        if (! array_key_exists($key, $payload) || ! is_string($payload[$key]) || $payload[$key] === '') {
            throw new DemoDataException('В order.json поле '.$path.' должно быть непустой строкой.');
        }

        return $payload[$key];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function nullableString(array $payload, string $key, string $path): ?string
    {
        if (! array_key_exists($key, $payload)) {
            throw new DemoDataException('В order.json поле '.$path.' должно быть строкой или null.');
        }

        $value = $payload[$key];
        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            throw new DemoDataException('В order.json поле '.$path.' должно быть строкой или null.');
        }

        return $value === '' ? null : $value;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function requiredBool(array $payload, string $key, string $path): bool
    {
        if (! array_key_exists($key, $payload) || ! is_bool($payload[$key])) {
            throw new DemoDataException('В order.json поле '.$path.' должно быть логическим значением.');
        }

        return $payload[$key];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function requiredNonNegativeCount(array $payload, string $key, string $path): int
    {
        $value = $this->requiredInt($payload, $key, $path);
        if ($value < 0) {
            throw new DemoDataException('В order.json поле '.$path.' должно быть неотрицательным целым числом.');
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function requiredNonNegativeKopecks(array $payload, string $key, string $path): int
    {
        $value = $this->requiredInt($payload, $key, $path);
        if ($value < 0) {
            throw new DemoDataException('В order.json указана отрицательная сумма.');
        }

        DemoAmountLimits::assertKopecks($value, $path);

        return $value;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function requiredPositiveInt(array $payload, string $key, string $path): int
    {
        $value = $this->requiredInt($payload, $key, $path);
        if ($value < 1) {
            throw new DemoDataException('В order.json поле '.$path.' должно быть положительным целым числом.');
        }

        return $value;
    }

    /**
     * Количество позиции: положительное целое в пределах учебного максимума.
     *
     * @param  array<string, mixed>  $payload
     */
    private function requiredQuantity(array $payload, string $key, string $path): int
    {
        $value = $this->requiredPositiveInt($payload, $key, $path);
        DemoAmountLimits::assertQuantity($value, $path);

        return $value;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function requiredInt(array $payload, string $key, string $path): int
    {
        if (! array_key_exists($key, $payload) || ! is_int($payload[$key])) {
            throw new DemoDataException('В order.json поле '.$path.' должно быть целым числом.');
        }

        return $payload[$key];
    }

    /**
     * Необязательные копейки позиции: null остаётся без цены, минус — повреждённый файл.
     *
     * @param  array<string, mixed>  $payload
     */
    private function nullableNonNegativeKopecks(array $payload, string $key, string $path): ?int
    {
        if (! array_key_exists($key, $payload)) {
            throw new DemoDataException('В order.json поле '.$path.' должно быть целым числом или null.');
        }

        $value = $payload[$key];
        if ($value === null) {
            return null;
        }

        if (! is_int($value)) {
            throw new DemoDataException('В order.json поле '.$path.' должно быть целым числом или null.');
        }

        if ($value < 0) {
            throw new DemoDataException('В order.json указана отрицательная сумма.');
        }

        DemoAmountLimits::assertKopecks($value, $path);

        return $value;
    }
}
