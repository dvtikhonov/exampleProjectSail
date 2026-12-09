<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Application\Port;

use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoRemoteCatalogDto;
use App\Modules\SchedulePhoto\Domain\Exception\SchedulePhotoDomainException;

/**
 * Локальное меню ресторана для scope фото-графика.
 *
 * Не ходит в PhotoText HTTP и не зависит от флага «Вкл. доступ AI».
 */
interface SchedulePhotoLocalMenuCatalogInterface
{
    /**
     * Категории и блюда ресторана, включая недоступные в меню дня.
     *
     * @throws SchedulePhotoDomainException ресторан не найден
     */
    public function getCatalog(int $restaurantId): SchedulePhotoRemoteCatalogDto;
}
