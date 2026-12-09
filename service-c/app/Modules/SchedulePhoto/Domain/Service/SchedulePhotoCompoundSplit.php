<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Domain\Service;

/**
 * Разбор сырой строки на блюда каталога.
 *
 * parts — полное однозначное покрытие (два блюда и больше).
 * note — строка похожа на список, но целиком её резать нельзя.
 * aliasFragment — единственный кусок, для которого можно записать алиас.
 */
final readonly class SchedulePhotoCompoundSplit
{
    /**
     * @param  list<SchedulePhotoCompoundSplitPart>|null  $parts
     */
    public function __construct(
        public ?array $parts = null,
        public ?string $note = null,
        public ?string $aliasFragment = null,
    ) {}

    public function isComplete(): bool
    {
        return $this->parts !== null && count($this->parts) >= 2;
    }

    /**
     * Составную строку нельзя записать в словарь целиком.
     */
    public function blocksWholeAlias(): bool
    {
        return $this->isComplete() || $this->note !== null;
    }
}
