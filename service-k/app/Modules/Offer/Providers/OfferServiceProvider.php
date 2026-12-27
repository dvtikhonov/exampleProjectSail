<?php

declare(strict_types=1);

namespace App\Modules\Offer\Providers;

use App\Modules\Offer\Contracts\OfferLinesQueryInterface;
use App\Modules\Offer\Services\OfferLinesService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * DI и маршруты модуля Offer.
 */
final class OfferServiceProvider extends ServiceProvider
{
    /**
     * Регистрирует порт позиций предложения.
     */
    public function register(): void
    {
        $this->app->bind(OfferLinesQueryInterface::class, OfferLinesService::class);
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
