<?php

declare(strict_types=1);

namespace App\Modules\BuyerRequest\DTO;

/**
 * Вариант переключателя демо-состояний.
 */
final readonly class DemoPresetOptionDto
{
    public function __construct(
        public string $value,
        public string $label,
    ) {}
}
