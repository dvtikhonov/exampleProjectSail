<?php

use Illuminate\Support\Facades\Route;

/*
| Корневой API service-k. Бизнес-маршруты подключают модули
| (BuyerRequest, Offer, Invoice) через свои routes.php.
*/

Route::get('/health', fn () => response()->json([
    'status' => 'ok',
    'service' => 'service-k',
]));
