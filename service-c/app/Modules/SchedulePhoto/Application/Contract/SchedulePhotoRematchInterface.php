<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Application\Contract;

use App\Modules\SchedulePhoto\Domain\Exception\SchedulePhotoDomainException;
use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoRunRecord;

/**
 * Повторное сопоставление наблюдений OCR с catalog scope.
 */
interface SchedulePhotoRematchInterface
{
    /**
     * Грузит scope, прогоняет retrieval и одним CAS пишет match_result и discarded.
     *
     * Допустим из ocr_running (первый проход) и из matched.
     * Из applying и applied не пишет. Прогон без observations — 409.
     *
     * @throws SchedulePhotoDomainException
     */
    public function rematch(string $runId): SchedulePhotoRunRecord;

    /**
     * Повтор владельца с экрана: только matched и только если наблюдения уже лежат на прогоне.
     * Чужой прогон неотличим от отсутствующего. Дальше тот же retrieval, что у {@see rematch()}.
     *
     * @throws SchedulePhotoDomainException
     */
    public function rematchOwned(string $runId, int $actorMaxUserId): SchedulePhotoRunRecord;
}
