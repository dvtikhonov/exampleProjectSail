<?php

declare(strict_types=1);

namespace App\Modules\Invoice\Services;

use App\Modules\Invoice\Contracts\InvoiceQueryInterface;
use App\Modules\Invoice\DTO\InvoiceFileDto;
use App\Modules\Invoice\DTO\InvoiceMetaDto;
use App\Modules\Shared\Contracts\InvoiceFileRepositoryInterface;
use App\Modules\Shared\DTO\DemoScenario;
use App\Modules\Shared\Exceptions\InvoiceNotAvailableException;

/**
 * Мета учебного счёта и выдача PDF. Оплату прототип не проводит.
 * Имя файла для страницы и Content-Disposition берётся из invoice.filename сценария.
 */
final class InvoiceService implements InvoiceQueryInterface
{
    private const MISSING_PDF_REASON = 'Учебный файл счёта недоступен. Скачивание временно невозможно.';

    public function __construct(
        private readonly InvoiceFileRepositoryInterface $files,
    ) {}

    /**
     * {@inheritdoc}
     */
    public function meta(DemoScenario $scenario): InvoiceMetaDto
    {
        $available = $scenario->invoiceAvailable && $this->files->exists();
        $unavailableReason = $scenario->invoiceUnavailableReason;

        if ($scenario->invoiceAvailable && ! $available) {
            $unavailableReason = self::MISSING_PDF_REASON;
        }

        $downloadUrl = $available
            ? '/api/requests/current/invoice/download?demo='.$scenario->preset->value
            : null;

        return new InvoiceMetaDto(
            demo: $scenario->preset->value,
            requestNumber: $scenario->number,
            available: $available,
            unavailableReason: $unavailableReason,
            number: $scenario->invoice->number,
            filename: $scenario->invoice->filename,
            isTraining: $scenario->invoice->isTraining,
            note: $scenario->invoice->note,
            downloadUrl: $downloadUrl,
            paymentStatus: $scenario->paymentStatus,
        );
    }

    /**
     * {@inheritdoc}
     */
    public function download(DemoScenario $scenario): InvoiceFileDto
    {
        if (! $scenario->invoiceAvailable) {
            throw new InvoiceNotAvailableException(
                $scenario->invoiceUnavailableReason ?? 'Счёт для этого состояния ещё недоступен.',
            );
        }

        if (! $this->files->exists()) {
            throw new InvoiceNotAvailableException(self::MISSING_PDF_REASON);
        }

        return new InvoiceFileDto(
            absolutePath: $this->files->absolutePath(),
            downloadFilename: $scenario->invoice->filename,
            mimeType: 'application/pdf',
        );
    }
}
