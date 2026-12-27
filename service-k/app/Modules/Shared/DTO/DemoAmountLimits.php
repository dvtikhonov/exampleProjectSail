<?php

declare(strict_types=1);

namespace App\Modules\Shared\DTO;

use App\Modules\Shared\Exceptions\DemoDataException;

/**
 * Верхние границы количества и сумм учебной заявки.
 *
 * Без потолка цена × количество переполняет int и даёт TypeError
 * вместо ошибки учебных данных.
 */
final class DemoAmountLimits
{
    /**
     * Учебный максимум количества в одной позиции.
     *
     * Потолок выбран так, чтобы учебная цена демо-надстройки
     * (1 875,00 ₽) × количество оставалась в пределах MAX_KOPECKS.
     */
    public const MAX_QUANTITY = 100_000;

    /**
     * Учебный максимум суммы: 1 000 000 000,00 ₽.
     */
    public const MAX_KOPECKS = 100_000_000_000;

    /**
     * Количество уже положительное; здесь только верхняя граница.
     *
     * @throws DemoDataException
     */
    public static function assertQuantity(int $quantity, string $path): void
    {
        if ($quantity > self::MAX_QUANTITY) {
            throw new DemoDataException('В order.json поле '.$path.' превышает допустимый максимум.');
        }
    }

    /**
     * Сумма уже неотрицательная; здесь только верхняя граница.
     *
     * @throws DemoDataException
     */
    public static function assertKopecks(int $kopecks, string $path): void
    {
        if ($kopecks > self::MAX_KOPECKS) {
            throw new DemoDataException('В order.json поле '.$path.' превышает допустимый максимум.');
        }
    }

    /**
     * Сумма строки: цена × количество, если произведение помещается в int.
     *
     * @throws DemoDataException
     */
    public static function lineTotalKopecks(int $unitPriceKopecks, int $quantity): int
    {
        if (
            $unitPriceKopecks > 0
            && $quantity > 0
            && $unitPriceKopecks > intdiv(PHP_INT_MAX, $quantity)
        ) {
            throw new DemoDataException(
                'В order.json произведение цены и количества не помещается в целое число.',
            );
        }

        $product = $unitPriceKopecks * $quantity;
        if (! is_int($product)) {
            throw new DemoDataException(
                'В order.json произведение цены и количества не помещается в целое число.',
            );
        }

        return $product;
    }
}
