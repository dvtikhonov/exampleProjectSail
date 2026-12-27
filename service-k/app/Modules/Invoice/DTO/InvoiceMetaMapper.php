<?php

declare(strict_types=1);

namespace App\Modules\Invoice\DTO;

/**
 * Публичный JSON меты учебного счёта.
 *
 * Общий маппер для эндпоинта счёта и снимка заявки.
 * Новое поле меты добавляется в одном месте.
 */
final class InvoiceMetaMapper
{
    /**
     * @return array{
     *     demo: string,
     *     requestNumber: string,
     *     available: bool,
     *     unavailableReason: ?string,
     *     number: string,
     *     filename: string,
     *     isTraining: bool,
     *     note: string,
     *     downloadUrl: ?string,
     *     paymentStatus: string
     * }
     */
    public static function toArray(InvoiceMetaDto $invoice): array
    {
        return [
            'demo' => $invoice->demo,
            'requestNumber' => $invoice->requestNumber,
            'available' => $invoice->available,
            'unavailableReason' => $invoice->unavailableReason,
            'number' => $invoice->number,
            'filename' => $invoice->filename,
            'isTraining' => $invoice->isTraining,
            'note' => $invoice->note,
            'downloadUrl' => $invoice->downloadUrl,
            'paymentStatus' => $invoice->paymentStatus,
        ];
    }
}
