<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Application\UseCase\Catalog;

use App\Modules\SchedulePhoto\Application\Contract\SchedulePhotoCatalogScopeBuilderInterface;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoCatalogScopeDishDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoRemoteCatalogDto;
use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoLocalMenuCatalogInterface;
use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoPhotoTextClientInterface;
use App\Modules\SchedulePhoto\Domain\Exception\SchedulePhotoDomainException;
use App\Modules\SchedulePhoto\Domain\Support\SchedulePhotoLocalHosts;

/**
 * Собирает список блюд scope из каталога выбранного origin.
 *
 * Локальный origin читает меню Food напрямую: сохранение алиаса и повторное
 * сопоставление не зависят от PhotoText HTTP и флага «Вкл. доступ AI».
 * Удалённый origin по-прежнему берёт каталог через PhotoText.
 */
final class SchedulePhotoCatalogScopeBuilder implements SchedulePhotoCatalogScopeBuilderInterface
{
    public function __construct(
        private readonly SchedulePhotoPhotoTextClientInterface $photoText,
        private readonly ?SchedulePhotoLocalMenuCatalogInterface $localMenu = null,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function build(string $baseUrl, int $restaurantId, array $categoryIds): array
    {
        if ($categoryIds === []) {
            throw new SchedulePhotoDomainException('Нужна хотя бы одна категория для OCR графика.', 422);
        }

        $wanted = [];
        foreach ($categoryIds as $id) {
            $wanted[(int) $id] = true;
        }

        $catalog = $this->catalogForOrigin($baseUrl, $restaurantId);
        if ($catalog->restaurantId !== $restaurantId) {
            throw new SchedulePhotoDomainException('Ресторан не найден на выбранном сервере.', 422);
        }

        $scope = [];
        $foundCategories = [];

        foreach ($catalog->categories as $category) {
            if (! isset($wanted[$category->id])) {
                continue;
            }
            $foundCategories[$category->id] = true;
            foreach ($category->dishes as $dish) {
                $scope[] = new SchedulePhotoCatalogScopeDishDto(
                    id: $dish->id,
                    name: $dish->name,
                    categoryId: $category->id,
                    categoryName: $category->name,
                );
            }
        }

        foreach (array_keys($wanted) as $categoryId) {
            if (! isset($foundCategories[$categoryId])) {
                throw new SchedulePhotoDomainException(
                    'Категория меню не найдена для выбранного ресторана.',
                    422,
                );
            }
        }

        if ($scope === []) {
            throw new SchedulePhotoDomainException(
                'В выбранных категориях нет блюд для OCR графика.',
                422,
            );
        }

        return $scope;
    }

    /**
     * Локальный хост — меню из базы. Иначе PhotoText на выбранном origin.
     */
    private function catalogForOrigin(string $baseUrl, int $restaurantId): SchedulePhotoRemoteCatalogDto
    {
        if ($this->localMenu !== null && SchedulePhotoLocalHosts::isLocalOrigin($baseUrl)) {
            return $this->localMenu->getCatalog($restaurantId);
        }

        return $this->photoText->getCatalog($baseUrl, $restaurantId);
    }
}
