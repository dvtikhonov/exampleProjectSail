<?php

declare(strict_types=1);

namespace App\Modules\BuyerRequest\Http\Resources;

use App\Modules\BuyerRequest\DTO\BuyerActionDto;
use App\Modules\BuyerRequest\DTO\CurrentRequestDto;
use App\Modules\BuyerRequest\DTO\DemoPresetOptionDto;
use App\Modules\BuyerRequest\DTO\TimelineStepDto;
use App\Modules\Invoice\DTO\InvoiceMetaMapper;
use App\Modules\Offer\DTO\OfferLineMapper;
use App\Modules\Offer\DTO\OfferTotalsMapper;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * JSON текущей заявки для публичной страницы кабинета.
 *
 * @mixin CurrentRequestDto
 */
final class CurrentRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var CurrentRequestDto $current */
        $current = $this->resource;

        return [
            'demo' => $current->demo,
            'number' => $current->number,
            'processingStatus' => $current->processingStatus,
            'processingStatusLabel' => $current->processingStatusLabel,
            'processingStatusDescription' => $current->processingStatusDescription,
            'paymentStatus' => $current->paymentStatus,
            'paymentStatusLabel' => $current->paymentStatusLabel,
            'processedCount' => $current->processedCount,
            'totalCount' => $current->totalCount,
            'currency' => $current->currency,
            'payer' => [
                'name' => $current->payer->name,
                'inn' => $current->payer->inn,
                'kpp' => $current->payer->kpp,
                'address' => $current->payer->address,
                'email' => $current->payer->email,
                'isFictional' => $current->payer->isFictional,
                'note' => $current->payer->note,
            ],
            'nextStep' => [
                'summary' => $current->nextStep->summary,
                'buyerActionRequired' => $current->nextStep->buyerActionRequired,
                'buyerActions' => array_map(
                    static fn (BuyerActionDto $action): array => [
                        'code' => $action->code,
                        'label' => $action->label,
                    ],
                    $current->nextStep->buyerActions,
                ),
            ],
            'timeline' => array_map(
                static fn (TimelineStepDto $step): array => [
                    'status' => $step->status,
                    'label' => $step->label,
                    'description' => $step->description,
                    'state' => $step->state,
                ],
                $current->timeline,
            ),
            'availablePresets' => array_map(
                static fn (DemoPresetOptionDto $preset): array => [
                    'value' => $preset->value,
                    'label' => $preset->label,
                ],
                $current->availablePresets,
            ),
            'lines' => OfferLineMapper::collection($current->offer->lines),
            'totals' => OfferTotalsMapper::toArray($current->offer->totals),
            'invoice' => InvoiceMetaMapper::toArray($current->invoice),
        ];
    }
}
