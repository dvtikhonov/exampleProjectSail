<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Domain\Enum;

/**
 * Решение retrieval по одной агрегированной строке OCR.
 *
 * skipped — строка вне сопоставления (день вне окна), каталог не смотрим.
 */
enum SchedulePhotoLineDecision: string
{
    case Matched = 'matched';
    case NotFound = 'not_found';
    case Ambiguous = 'ambiguous';
    case Skipped = 'skipped';
}
