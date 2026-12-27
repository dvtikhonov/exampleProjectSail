<?php

declare(strict_types=1);

use App\Modules\Invoice\Http\Controllers\InvoiceController;
use Illuminate\Support\Facades\Route;

/*
| Публичные маршруты модуля Invoice.
*/

Route::get('/requests/current/invoice', [InvoiceController::class, 'show']);
Route::get('/requests/current/invoice/download', [InvoiceController::class, 'download']);
