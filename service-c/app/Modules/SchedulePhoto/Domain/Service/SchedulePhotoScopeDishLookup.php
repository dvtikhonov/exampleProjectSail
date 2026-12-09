<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Domain\Service;

use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoCatalogScopeDishDto;
use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoAliasDictionaryInterface;

/**
 * Поиск канонического имени блюда в catalog scope (та же нормализация ключа, что у словаря).
 */
final class SchedulePhotoScopeDishLookup
{
    public function __construct(
        private readonly SchedulePhotoAliasDictionaryInterface $aliasDictionary,
    ) {}

    /**
     * Имя блюда из scope с нормализацией ключа словаря алиасов.
     *
     * @param  list<SchedulePhotoCatalogScopeDishDto>  $scope
     */
    public function findScopeDishName(array $scope, string $dishName): ?string
    {
        $found = $this->findScopeDishes($scope, $dishName);

        return $found[0]->name ?? null;
    }

    /**
     * Все блюда scope с тем же нормализованным ключом.
     *
     * Одинаковое имя в двух категориях возвращается двумя элементами,
     * чтобы retrieval оставил строку неразрешённой.
     *
     * @param  list<SchedulePhotoCatalogScopeDishDto>  $scope
     * @return list<SchedulePhotoCatalogScopeDishDto>
     */
    public function findScopeDishes(array $scope, string $dishName): array
    {
        $needle = $this->aliasDictionary->normalizeKey($dishName);
        if ($needle === '') {
            return [];
        }

        $found = [];
        foreach ($scope as $dish) {
            if ($this->aliasDictionary->normalizeKey($dish->name) === $needle) {
                $found[] = $dish;
            }
        }

        return $found;
    }
}
