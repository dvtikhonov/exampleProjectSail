<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Учебные материалы прототипа
    |--------------------------------------------------------------------------
    |
    | Источник истины — order.json. Имя скачиваемого PDF берётся из invoice.filename
    | и должно быть безопасным basename без пути и управляющих символов.
    | PDF отдаётся модулем Invoice.
    |
    */

    'order_json' => storage_path('demo/order.json'),
    'invoice_pdf' => storage_path('demo/invoice-demo.pdf'),

];
