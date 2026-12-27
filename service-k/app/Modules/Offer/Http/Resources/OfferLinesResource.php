<?php

declare(strict_types=1);

namespace App\Modules\Offer\Http\Resources;

use App\Modules\Offer\DTO\OfferLineMapper;
use App\Modules\Offer\DTO\OfferLinesDto;
use App\Modules\Offer\DTO\OfferTotalsMapper;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * JSON позиций предложения и итога по подобранным строкам.
 *
 * @mixin OfferLinesDto
 */
final class OfferLinesResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var OfferLinesDto $offer */
        $offer = $this->resource;

        return [
            'demo' => $offer->demo,
            'requestNumber' => $offer->requestNumber,
            'lines' => OfferLineMapper::collection($offer->lines),
            'totals' => OfferTotalsMapper::toArray($offer->totals),
        ];
    }
}
