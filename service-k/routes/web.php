<?php

use Illuminate\Support\Facades\Route;

/*
| SPA кабинета. Префикс /api оставлен API-маршрутам:
| неизвестный /api/* не должен отдавать HTML-оболочку.
*/
Route::view('/{any?}', 'spa')
    ->where('any', '^(?!api(?:/|$)).*')
    ->name('spa');
