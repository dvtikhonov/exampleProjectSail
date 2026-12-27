<?php

declare(strict_types=1);

namespace App\Modules\Shared\DTO;

/**
 * Подписи про ещё не подобранные позиции.
 * Число берётся из totalCount − processedCount и склоняется по русским правилам.
 */
final class RemainingPositionsCopy
{
    /**
     * Сколько позиций ещё ждут подбора. Отрицательная разница считается нулём.
     */
    public static function count(int $processedCount, int $totalCount): int
    {
        return max(0, $totalCount - $processedCount);
    }

    /**
     * Русская форма по числу: 1 позиция, 2 позиции, 5 позиций.
     */
    public static function plural(int $count, string $one, string $few, string $many): string
    {
        $n = abs($count);
        $mod10 = $n % 10;
        $mod100 = $n % 100;

        if ($mod10 === 1 && $mod100 !== 11) {
            return $one;
        }

        if ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 10 || $mod100 >= 20)) {
            return $few;
        }

        return $many;
    }

    /**
     * Хвост следующего шага: «пока не подобрана оставшаяся позиция».
     */
    public static function untilMatchedClause(int $remaining): string
    {
        if ($remaining === 1) {
            return 'пока не подобрана оставшаяся позиция';
        }

        if ($remaining <= 0) {
            return 'пока не подобраны оставшиеся позиции';
        }

        $verb = self::plural($remaining, 'подобрана', 'подобраны', 'подобраны');
        $noun = self::plural(
            $remaining,
            'оставшаяся позиция',
            'оставшиеся позиции',
            'оставшихся позиций',
        );

        return 'пока не '.$verb.' '.$remaining.' '.$noun;
    }

    /**
     * Фраза после «подбора»: «оставшейся позиции» / «2 оставшихся позиций».
     */
    public static function afterMatchingPhrase(int $remaining): string
    {
        if ($remaining === 1) {
            return 'оставшейся позиции';
        }

        if ($remaining <= 0) {
            return 'оставшихся позиций';
        }

        $noun = self::plural(
            $remaining,
            'оставшейся позиции',
            'оставшихся позиций',
            'оставшихся позиций',
        );

        return $remaining.' '.$noun;
    }

    /**
     * Подпись действия покупателя: «Дождаться подбора оставшейся позиции».
     */
    public static function waitMatchingActionLabel(int $remaining): string
    {
        return 'Дождаться подбора '.self::afterMatchingPhrase($remaining);
    }

    /**
     * Причина, почему счёт ещё нельзя скачать при частичном предложении.
     */
    public static function invoiceUnavailableReason(int $remaining): string
    {
        return 'Счёт появится после подбора '.self::afterMatchingPhrase($remaining)
            .'. Сейчас предложение готово частично.';
    }

    /**
     * Пояснение к предварительному итогу частичного предложения.
     */
    public static function partialTotalNote(
        int $processedCount,
        int $totalCount,
        string $formattedTotal,
    ): string {
        $remaining = self::count($processedCount, $totalCount);

        return 'Сумма предварительная: подобрано '.$processedCount.' из '.$totalCount
            .' позиций. После подбора '.self::afterMatchingPhrase($remaining)
            .' итог и счёт могут измениться. Итого сейчас: '.$formattedTotal.'.';
    }
}
