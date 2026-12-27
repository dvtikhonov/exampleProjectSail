<?php

declare(strict_types=1);

namespace App\Modules\BuyerRequest\Contracts;

use App\Modules\BuyerRequest\DTO\CurrentRequestDto;
use App\Modules\Shared\Enums\DemoPreset;

/**
 * Сборка публичного снимка текущей заявки.
 */
interface CurrentRequestServiceInterface
{
    /**
     * Возвращает заявку, статусы, позиции и мету счёта.
     */
    public function show(DemoPreset $preset): CurrentRequestDto;
}
