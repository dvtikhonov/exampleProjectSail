<?php

declare(strict_types=1);

namespace App\Modules\Shared\Contracts;

/**
 * Доступ к учебному PDF-счёту на диске.
 */
interface InvoiceFileRepositoryInterface
{
    /**
     * Абсолютный путь к invoice-demo.pdf.
     */
    public function absolutePath(): string;

    /**
     * Файл существует и читается.
     */
    public function exists(): bool;
}
