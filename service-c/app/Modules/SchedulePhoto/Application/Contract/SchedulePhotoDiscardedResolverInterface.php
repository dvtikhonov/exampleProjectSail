<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Application\Contract;

use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoResolveDiscardedDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoResolveResultDto;
use App\Modules\SchedulePhoto\Domain\Exception\SchedulePhotoDomainException;

/**
 * Human-resolve отброшенной OCR-строки: алиас и полный rematch наблюдений.
 */
interface SchedulePhotoDiscardedResolverInterface
{
    /**
     * Канон (алиас или dish_name) и даты проверяются, ручные даты пишутся в наблюдение.
     * Ручной dish_name сохраняется в словарь, затем retrieval проходит по всем наблюдениям.
     * Одинаковый сырой текст закрывается вместе.
     * Только создатель; чужой прогон неотличим от отсутствующего.
     * Сбой записи алиаса не запускает retrieval.
     * Прогон без observations — 409, словарь не пишется.
     *
     * @throws SchedulePhotoDomainException
     */
    public function resolveDiscarded(SchedulePhotoResolveDiscardedDto $dto, int $actorMaxUserId): SchedulePhotoResolveResultDto;
}
