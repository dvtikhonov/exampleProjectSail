<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Domain\Service;

/**
 * Разбор сырой строки на блюда каталога.
 *
 * parts — полное однозначное покрытие (два блюда и больше).
 * segments — список по «;» и «,», в котором хотя бы один кусок уже блюдо каталога.
 *   Каждый кусок — отдельная строка, в том числе сосед без канона.
 * note и aliasFragment — для сырой строки, которая ещё хранится целиком:
 *   алиас пишется только на один кусок без канона.
 */
final readonly class SchedulePhotoCompoundSplit
{
    /**
     * @param  list<SchedulePhotoCompoundSplitPart>|null  $parts
     * @param  list<SchedulePhotoCompoundSegment>|null  $segments
     */
    public function __construct(
        public ?array $parts = null,
        public ?string $note = null,
        public ?string $aliasFragment = null,
        public ?array $segments = null,
    ) {}

    public function isComplete(): bool
    {
        return $this->parts !== null && count($this->parts) >= 2;
    }

    /**
     * Список по знакам препинания уже разобран на отдельные строки.
     */
    public function hasSeparateLines(): bool
    {
        return $this->segments !== null && count($this->segments) >= 2;
    }

    /**
     * Составную строку нельзя записать в словарь целиком.
     */
    public function blocksWholeAlias(): bool
    {
        return $this->isComplete() || $this->note !== null;
    }
}
