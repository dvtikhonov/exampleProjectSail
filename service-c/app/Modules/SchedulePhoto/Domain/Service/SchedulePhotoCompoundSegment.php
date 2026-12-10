<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Domain\Service;

use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoCatalogScopeDishDto;
use App\Modules\SchedulePhoto\Domain\Enum\SchedulePhotoLineDecision;

/**
 * Один кусок списка по «;» или «,».
 *
 * Строка retrieval совпадает с решением: одно блюдо, несколько кандидатов или пусто.
 */
final readonly class SchedulePhotoCompoundSegment
{
    /**
     * @param  list<SchedulePhotoCatalogScopeDishDto>  $candidates
     */
    public function __construct(
        public string $title,
        public SchedulePhotoLineDecision $decision,
        public ?SchedulePhotoCatalogScopeDishDto $dish = null,
        public array $candidates = [],
        public ?string $aliasFragment = null,
    ) {}
}
