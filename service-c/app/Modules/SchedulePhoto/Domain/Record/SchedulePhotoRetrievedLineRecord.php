<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Domain\Record;

use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoCatalogScopeDishDto;
use App\Modules\SchedulePhoto\Domain\Enum\SchedulePhotoLineDecision;

/**
 * Результат retrieval по одной строке сопоставления.
 *
 * Составная OCR-строка может дать несколько таких записей.
 * dish заполнен только при matched. candidates — при ambiguous.
 * reason при not_found — пояснение частичного разреза. aliasFragment — кусок для алиаса.
 */
readonly class SchedulePhotoRetrievedLineRecord
{
    /**
     * @param  list<string>  $dates
     * @param  list<SchedulePhotoCatalogScopeDishDto>  $candidates
     */
    public function __construct(
        public string $rawTitle,
        public array $dates,
        public SchedulePhotoLineDecision $decision,
        public ?SchedulePhotoCatalogScopeDishDto $dish = null,
        public array $candidates = [],
        public ?string $reason = null,
        public ?string $aliasFragment = null,
    ) {}
}
