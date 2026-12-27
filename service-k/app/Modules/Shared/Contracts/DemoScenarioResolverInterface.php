<?php

declare(strict_types=1);

namespace App\Modules\Shared\Contracts;

use App\Modules\Shared\DTO\DemoScenario;
use App\Modules\Shared\Enums\DemoPreset;

/**
 * Собирает согласованное демо-состояние по пресету.
 */
interface DemoScenarioResolverInterface
{
    /**
     * Возвращает сценарий для query-параметра demo.
     */
    public function resolve(DemoPreset $preset): DemoScenario;
}
