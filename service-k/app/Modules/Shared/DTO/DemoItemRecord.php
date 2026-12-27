<?php

declare(strict_types=1);

namespace App\Modules\Shared\DTO;

use App\Modules\Shared\Exceptions\DemoDataException;

/**
 * Позиция учебной заявки: имя клиента и предложение поставщика.
 */
final readonly class DemoItemRecord
{
    public function __construct(
        public int $id,
        public string $clientName,
        public ?string $supplierName,
        public ?string $supplierSku,
        public int $quantity,
        public string $unit,
        public ?int $unitPriceKopecks,
        public ?int $lineTotalKopecks,
        public ?string $shippingEta,
        public string $status,
    ) {}

    /**
     * Позиция без предложения поставщика.
     */
    public function asPending(): self
    {
        return new self(
            id: $this->id,
            clientName: $this->clientName,
            supplierName: null,
            supplierSku: null,
            quantity: $this->quantity,
            unit: $this->unit,
            unitPriceKopecks: null,
            lineTotalKopecks: null,
            shippingEta: null,
            status: 'pending',
        );
    }

    /**
     * Подставляет учебное предложение поставщика для демо «10 из 10».
     *
     * @throws DemoDataException если цена × количество не помещается в int
     */
    public function asMatched(
        string $supplierName,
        string $supplierSku,
        int $unitPriceKopecks,
        string $shippingEta,
    ): self {
        return new self(
            id: $this->id,
            clientName: $this->clientName,
            supplierName: $supplierName,
            supplierSku: $supplierSku,
            quantity: $this->quantity,
            unit: $this->unit,
            unitPriceKopecks: $unitPriceKopecks,
            lineTotalKopecks: DemoAmountLimits::lineTotalKopecks($unitPriceKopecks, $this->quantity),
            shippingEta: $shippingEta,
            status: 'matched',
        );
    }

    public function isMatched(): bool
    {
        return $this->status === 'matched';
    }

    /**
     * Позиция ещё без предложения поставщика.
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
}
