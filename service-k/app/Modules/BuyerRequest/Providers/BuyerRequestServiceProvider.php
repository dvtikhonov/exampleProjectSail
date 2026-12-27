<?php

declare(strict_types=1);

namespace App\Modules\BuyerRequest\Providers;

use App\Modules\BuyerRequest\Contracts\CurrentRequestServiceInterface;
use App\Modules\BuyerRequest\Services\CurrentRequestService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * DI и маршруты модуля BuyerRequest.
 */
final class BuyerRequestServiceProvider extends ServiceProvider
{
    /**
     * Регистрирует сервис текущей заявки.
     */
    public function register(): void
    {
        $this->app->bind(CurrentRequestServiceInterface::class, CurrentRequestService::class);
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
