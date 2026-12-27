<?php

declare(strict_types=1);

namespace App\Modules\Shared\Contracts;

use App\Modules\Shared\DTO\DemoOrderRecord;

/**
 * Чтение учебной заявки. Реализация работает с JSON, не с таблицами.
 */
interface DemoOrderRepositoryInterface
{
    /**
     * Загружает order.json как доменный снимок.
     */
    public function getOrder(): DemoOrderRecord;
}
