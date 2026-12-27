<?php

declare(strict_types=1);

namespace App\Modules\BuyerRequest\DTO;

/**
 * Шаг шкалы обработки: пройден, текущий или впереди.
 */
final readonly class TimelineStepDto
{
    public function __construct(
        public string $status,
        public string $label,
        public string $description,
        public string $state,
    ) {}
}
