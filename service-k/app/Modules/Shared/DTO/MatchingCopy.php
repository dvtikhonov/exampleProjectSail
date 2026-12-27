<?php

declare(strict_types=1);

namespace App\Modules\Shared\DTO;

/**
 * Подписи, пока ни одна позиция ещё не подобрана.
 *
 * Один источник для пресета matching и для partial-unpaid без matched-строк.
 */
final class MatchingCopy
{
    /**
     * Причина, почему счёт ещё нельзя скачать во время подбора.
     */
    public static function invoiceUnavailableReason(): string
    {
        return 'Счёт появится после подбора товаров. Сейчас компания ещё готовит предложение.';
    }

    /**
     * Пояснение к предварительному итогу, пока идёт подбор предложений.
     */
    public static function totalNote(): string
    {
        return 'Итог появится, когда будут подобраны первые позиции. Сейчас идёт подбор предложений поставщиков.';
    }
}
