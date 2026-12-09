<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Application\Contract;

use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoOcrCallbackDto;
use App\Modules\SchedulePhoto\Domain\Exception\SchedulePhotoDomainException;
use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoRunRecord;

/**
 * Колбэк sidecar после vision OCR.
 */
interface SchedulePhotoOcrCallbackInterface
{
    /**
     * Колбэк sidecar: observations → retrieval, либо старые entries → schedule/match.
     *
     * @throws SchedulePhotoDomainException
     */
    public function completeOcr(SchedulePhotoOcrCallbackDto $dto): SchedulePhotoRunRecord;
}
