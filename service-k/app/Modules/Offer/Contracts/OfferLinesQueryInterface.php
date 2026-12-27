<?php

declare(strict_types=1);

namespace App\Modules\Offer\Contracts;

use App\Modules\Offer\DTO\OfferLinesDto;
use App\Modules\Shared\DTO\DemoScenario;

/**
 * Порт модуля Offer: позиции и итог для заявки.
 */
interface OfferLinesQueryInterface
{
    /**
     * Собирает строки предложения из уже полученного демо-сценария.
     */
    public function lines(DemoScenario $scenario): OfferLinesDto;
}
