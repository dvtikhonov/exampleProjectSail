<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Infrastructure\FoodMax;

use App\Contracts\Food\Menu\MenuQueryServiceInterface;
use App\DTO\Food\Menu\DishDto;
use App\DTO\Food\Menu\MenuCategoryDto;
use App\Exceptions\Food\FoodDomainException;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoRemoteCatalogCategoryDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoRemoteCatalogDishDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoRemoteCatalogDto;
use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoLocalMenuCatalogInterface;
use App\Modules\SchedulePhoto\Domain\Exception\SchedulePhotoDomainException;

/**
 * Адаптер меню Food: локальный каталог для сопоставления алиасов.
 */
final class FoodMaxSchedulePhotoLocalMenuCatalog implements SchedulePhotoLocalMenuCatalogInterface
{
    public function __construct(
        private readonly MenuQueryServiceInterface $menuQuery,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function getCatalog(int $restaurantId): SchedulePhotoRemoteCatalogDto
    {
        try {
            $menu = $this->menuQuery->getRestaurantMenu($restaurantId, includeUnavailable: true);
        } catch (FoodDomainException) {
            throw new SchedulePhotoDomainException(
                'Ресторан не найден на выбранном сервере.',
                422,
            );
        }

        $categories = [];
        foreach ($menu->categories as $category) {
            $categories[] = $this->mapCategory($category);
        }

        return new SchedulePhotoRemoteCatalogDto(
            restaurantId: $menu->restaurantId,
            restaurantName: $menu->restaurantName,
            categories: $categories,
        );
    }

    /**
     * Категория меню Food → категория каталога scope.
     */
    private function mapCategory(MenuCategoryDto $category): SchedulePhotoRemoteCatalogCategoryDto
    {
        $dishes = [];
        foreach ($category->dishes as $dish) {
            $dishes[] = $this->mapDish($dish);
        }

        return new SchedulePhotoRemoteCatalogCategoryDto(
            id: $category->id,
            name: $category->name,
            dishes: $dishes,
        );
    }

    /**
     * Блюдо меню Food → блюдо каталога scope.
     */
    private function mapDish(DishDto $dish): SchedulePhotoRemoteCatalogDishDto
    {
        return new SchedulePhotoRemoteCatalogDishDto(
            id: $dish->id,
            name: $dish->name,
        );
    }
}
