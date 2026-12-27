<?php

declare(strict_types=1);

namespace App\Modules\Invoice\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Invoice\Contracts\InvoiceQueryInterface;
use App\Modules\Invoice\Http\Resources\InvoiceMetaResource;
use App\Modules\Shared\Contracts\DemoScenarioResolverInterface;
use App\Modules\Shared\Http\Requests\DemoPresetRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Мета учебного счёта и скачивание PDF.
 */
final class InvoiceController extends Controller
{
    public function __construct(
        private readonly DemoScenarioResolverInterface $scenarios,
        private readonly InvoiceQueryInterface $invoices,
    ) {}

    /**
     * GET /api/requests/current/invoice?demo=
     */
    public function show(DemoPresetRequest $request): JsonResponse
    {
        $payload = $this->invoices->meta($this->scenarios->resolve($request->preset()));

        return (new InvoiceMetaResource($payload))
            ->response()
            ->setStatusCode(200);
    }

    /**
     * GET /api/requests/current/invoice/download?demo=
     */
    public function download(DemoPresetRequest $request): BinaryFileResponse
    {
        $file = $this->invoices->download($this->scenarios->resolve($request->preset()));

        return response()->download(
            $file->absolutePath,
            $file->downloadFilename,
            ['Content-Type' => $file->mimeType],
        );
    }
}
