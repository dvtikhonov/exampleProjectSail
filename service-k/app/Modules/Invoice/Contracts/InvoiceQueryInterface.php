<?php

declare(strict_types=1);

namespace App\Modules\Invoice\Contracts;

use App\Modules\Invoice\DTO\InvoiceFileDto;
use App\Modules\Invoice\DTO\InvoiceMetaDto;
use App\Modules\Shared\DTO\DemoScenario;

/**
 * Порт модуля Invoice: мета счёта и файл для скачивания.
 */
interface InvoiceQueryInterface
{
    /**
     * Мета счёта из уже полученного демо-сценария.
     */
    public function meta(DemoScenario $scenario): InvoiceMetaDto;

    /**
     * PDF для скачивания. Если счёт ещё не готов или учебный файл отсутствует — исключение.
     */
    public function download(DemoScenario $scenario): InvoiceFileDto;
}
