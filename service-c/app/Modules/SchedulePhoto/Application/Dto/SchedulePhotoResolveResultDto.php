<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Application\Dto;

use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoRunRecord;

/**
 * Результат resolve-discarded: прогон после полного rematch.
 *
 * Сбой записи алиаса сюда не попадает: retrieval в этом случае не запускается.
 */
readonly class SchedulePhotoResolveResultDto
{
    public function __construct(
        public SchedulePhotoRunRecord $run,
    ) {}
}
