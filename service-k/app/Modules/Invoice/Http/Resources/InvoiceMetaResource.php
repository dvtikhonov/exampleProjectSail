<?php

declare(strict_types=1);

namespace App\Modules\Invoice\Http\Resources;

use App\Modules\Invoice\DTO\InvoiceMetaDto;
use App\Modules\Invoice\DTO\InvoiceMetaMapper;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * JSON-мета учебного счёта.
 *
 * @mixin InvoiceMetaDto
 */
final class InvoiceMetaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var InvoiceMetaDto $invoice */
        $invoice = $this->resource;

        return InvoiceMetaMapper::toArray($invoice);
    }
}
