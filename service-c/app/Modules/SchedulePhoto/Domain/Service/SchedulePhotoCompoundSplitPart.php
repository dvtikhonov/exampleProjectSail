<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Domain\Service;

use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoCatalogScopeDishDto;

/**
 * Один кусок составной OCR-строки, однозначно найденный в catalog scope.
 */
final readonly class SchedulePhotoCompoundSplitPart
{
    public function __construct(
        public string $title,
        public SchedulePhotoCatalogScopeDishDto $dish,
    ) {}
}
