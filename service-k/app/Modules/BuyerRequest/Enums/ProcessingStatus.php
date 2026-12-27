<?php

declare(strict_types=1);

namespace App\Modules\BuyerRequest\Enums;

/**
 * Статус обработки заявки глазами покупателя.
 */
enum ProcessingStatus: string
{
    case Received = 'received';
    case Matching = 'matching';
    case OfferPartial = 'offer_partial';
    case OfferReady = 'offer_ready';
    case Fulfilling = 'fulfilling';
    case Shipped = 'shipped';

    /**
     * Понятное покупателю название этапа.
     */
    public function label(): string
    {
        return match ($this) {
            self::Received => 'Заявка принята',
            self::Matching => 'Подбираем товары',
            self::OfferPartial => 'Предложение частично готово',
            self::OfferReady => 'Предложение готово',
            self::Fulfilling => 'Готовим отгрузку',
            self::Shipped => 'Отгружено',
        };
    }

    /**
     * Подпись для текущего экрана: у частичного предложения — доля подобранных позиций.
     */
    public function labelForBuyer(int $processedCount, int $totalCount): string
    {
        $label = $this->label();

        if ($this !== self::OfferPartial || $totalCount <= 0) {
            return $label;
        }

        $percent = (int) round(($processedCount / $totalCount) * 100);

        return $label.' ('.$percent.'%)';
    }

    /**
     * Краткое пояснение текущего этапа.
     */
    public function description(): string
    {
        return match ($this) {
            self::Received => 'Компания получила список товаров.',
            self::Matching => 'Идёт подбор предложений поставщиков.',
            self::OfferPartial => 'Часть позиций уже подобрана, итог предварительный.',
            self::OfferReady => 'Все позиции подобраны, итог окончательный по составу.',
            self::Fulfilling => 'Оплата получена, компания готовит отгрузку.',
            self::Shipped => 'Товары отгружены.',
        };
    }

    /**
     * Порядок этапов на шкале обработки.
     *
     * @return list<self>
     */
    public static function timeline(): array
    {
        return [
            self::Received,
            self::Matching,
            self::OfferPartial,
            self::OfferReady,
            self::Fulfilling,
            self::Shipped,
        ];
    }
}
