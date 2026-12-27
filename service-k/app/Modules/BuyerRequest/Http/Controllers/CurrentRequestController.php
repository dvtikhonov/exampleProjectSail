<?php

declare(strict_types=1);

namespace App\Modules\BuyerRequest\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BuyerRequest\Contracts\CurrentRequestServiceInterface;
use App\Modules\BuyerRequest\Http\Resources\CurrentRequestResource;
use App\Modules\Shared\Http\Requests\DemoPresetRequest;
use Illuminate\Http\JsonResponse;

/**
 * Публичный снимок текущей заявки. Вход не требуется.
 */
final class CurrentRequestController extends Controller
{
    public function __construct(
        private readonly CurrentRequestServiceInterface $currentRequest,
    ) {}

    /**
     * GET /api/requests/current?demo=
     */
    public function show(DemoPresetRequest $request): JsonResponse
    {
        $payload = $this->currentRequest->show($request->preset());

        return (new CurrentRequestResource($payload))
            ->response()
            ->setStatusCode(200);
    }
}
