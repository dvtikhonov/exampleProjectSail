<?php

declare(strict_types=1);

use App\Modules\BuyerRequest\Http\Controllers\CurrentRequestController;
use Illuminate\Support\Facades\Route;

/*
| Публичные маршруты модуля BuyerRequest.
*/

Route::get('/requests/current', [CurrentRequestController::class, 'show']);
