<?php

use App\Modules\BuyerRequest\Providers\BuyerRequestServiceProvider;
use App\Modules\Invoice\Providers\InvoiceServiceProvider;
use App\Modules\Offer\Providers\OfferServiceProvider;
use App\Modules\Shared\Providers\SharedServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    SharedServiceProvider::class,
    BuyerRequestServiceProvider::class,
    OfferServiceProvider::class,
    InvoiceServiceProvider::class,
];
