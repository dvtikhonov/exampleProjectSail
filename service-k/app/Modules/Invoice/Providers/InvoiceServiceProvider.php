<?php

declare(strict_types=1);

namespace App\Modules\Invoice\Providers;

use App\Modules\Invoice\Contracts\InvoiceQueryInterface;
use App\Modules\Invoice\Services\InvoiceService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * DI и маршруты модуля Invoice.
 */
final class InvoiceServiceProvider extends ServiceProvider
{
    /**
     * Регистрирует порт учебного счёта.
     */
    public function register(): void
    {
        $this->app->bind(InvoiceQueryInterface::class, InvoiceService::class);
    }

    /**
     * Подключает публичные маршруты модуля под prefix /api.
     */
    public function boot(): void
    {
        Route::middleware('api')
            ->prefix('api')
            ->group(__DIR__.'/../routes.php');
    }
}
