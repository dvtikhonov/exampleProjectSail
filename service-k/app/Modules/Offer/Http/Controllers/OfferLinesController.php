<?php

declare(strict_types=1);

namespace App\Modules\Offer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Offer\Contracts\OfferLinesQueryInterface;
use App\Modules\Offer\Http\Resources\OfferLinesResource;
use App\Modules\Shared\Contracts\DemoScenarioResolverInterface;
use App\Modules\Shared\Http\Requests\DemoPresetRequest;
use Illuminate\Http\JsonResponse;

/**
 * Публичный список позиций текущей заявки.
 */
final class OfferLinesController extends Controller
{
    public function __construct(
        private readonly DemoScenarioResolverInterface $scenarios,
        private readonly OfferLinesQueryInterface $offerLines,
    ) {}

    /**
     * GET /api/requests/current/lines?demo=
     */
    public function show(DemoPresetRequest $request): JsonResponse
    {
        $payload = $this->offerLines->lines($this->scenarios->resolve($request->preset()));

        return (new OfferLinesResource($payload))
            ->response()
            ->setStatusCode(200);
    }
}
