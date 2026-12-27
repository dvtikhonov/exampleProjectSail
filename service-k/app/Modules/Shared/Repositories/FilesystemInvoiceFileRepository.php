<?php

declare(strict_types=1);

namespace App\Modules\Shared\Repositories;

use App\Modules\Shared\Contracts\InvoiceFileRepositoryInterface;
use App\Modules\Shared\Exceptions\DemoDataException;

/**
 * Учебный PDF лежит в storage/demo и отдаётся как вложение.
 */
final class FilesystemInvoiceFileRepository implements InvoiceFileRepositoryInterface
{
    public function __construct(
        private readonly string $invoicePdfPath,
    ) {}

    /**
     * {@inheritdoc}
     */
    public function absolutePath(): string
    {
        if (! $this->exists()) {
            throw new DemoDataException('Учебный файл invoice-demo.pdf недоступен.');
        }

        return $this->invoicePdfPath;
    }

    /**
     * {@inheritdoc}
     */
    public function exists(): bool
    {
        return is_readable($this->invoicePdfPath);
    }
}
