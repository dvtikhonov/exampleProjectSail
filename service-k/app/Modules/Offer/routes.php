<?php

declare(strict_types=1);

use App\Modules\Offer\Http\Controllers\OfferLinesController;
use Illuminate\Support\Facades\Route;

/*
| Публичные маршруты модуля Offer.
*/

Route::get('/requests/current/lines', [OfferLinesController::class, 'show']);
