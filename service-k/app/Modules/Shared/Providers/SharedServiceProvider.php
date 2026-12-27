<?php

declare(strict_types=1);

namespace App\Modules\Shared\Providers;

use App\Modules\Shared\Contracts\DemoOrderRepositoryInterface;
use App\Modules\Shared\Contracts\DemoScenarioResolverInterface;
use App\Modules\Shared\Contracts\InvoiceFileRepositoryInterface;
use App\Modules\Shared\Repositories\FilesystemInvoiceFileRepository;
use App\Modules\Shared\Repositories\JsonDemoOrderRepository;
use App\Modules\Shared\Services\DemoScenarioResolver;
use Illuminate\Support\ServiceProvider;

/**
 * DI модуля Shared: JSON-заявка, демо-сценарий и учебный PDF.
 */
final class SharedServiceProvider extends ServiceProvider
{
    /**
     * Регистрирует контракты Shared.
     */
    public function register(): void
    {
        $this->app->singleton(DemoOrderRepositoryInterface::class, function (): JsonDemoOrderRepository {
            return new JsonDemoOrderRepository((string) config('demo.order_json'));
        });

        $this->app->singleton(DemoScenarioResolverInterface::class, DemoScenarioResolver::class);

        $this->app->singleton(InvoiceFileRepositoryInterface::class, function (): FilesystemInvoiceFileRepository {
            return new FilesystemInvoiceFileRepository(
                (string) config('demo.invoice_pdf'),
            );
        });
    }
}
