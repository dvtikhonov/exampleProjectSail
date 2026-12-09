<?php

declare(strict_types=1);

namespace Tests\Feature\SchedulePhoto;

use App\Enums\Food\Review\FoodOrderAdminRole;
use App\Models\Max\MaxUser;
use App\Modules\SchedulePhoto\Application\Contract\SchedulePhotoCatalogScopeBuilderInterface;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoCatalogScopeDishDto;
use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoAliasDictionaryInterface;
use App\Modules\SchedulePhoto\Domain\Enum\SchedulePhotoRunStatus;
use App\Modules\SchedulePhoto\Infrastructure\Persistence\Eloquent\SchedulePhotoRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\AuthenticatesMaxMiniAppUser;
use Tests\Support\ResetsFoodDomainTables;
use Tests\TestCase;

/**
 * Feature: POST /api/food/admin/schedule-photo/runs/{id}/rematch.
 */
class AdminSchedulePhotoRematchApiTest extends TestCase
{
    use AuthenticatesMaxMiniAppUser;
    use RefreshDatabase;
    use ResetsFoodDomainTables;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resetFoodDomainTables();
    }

    public function test_rematch_rewrites_snapshot_from_saved_observations(): void
    {
        $menu = $this->menuManagerAuth(71_060);
        $runId = (string) Str::uuid();
        $canon = 'Салат с ветчиной';

        SchedulePhotoRun::query()->create([
            'id' => $runId,
            'status' => SchedulePhotoRunStatus::Matched,
            'base_url' => 'http://localhost:8083',
            'date_from' => '2026-08-13',
            'date_to' => '2026-08-19',
            'restaurant_id' => 1,
            'category_ids' => [2],
            'created_by_max_user_id' => 71_060,
            'photo_path' => '/tmp/photo.jpg',
            'match_result' => [
                'matched_count' => 0,
                'matched' => [],
                'issues' => [],
                'date_from' => '2026-08-13',
                'date_to' => '2026-08-19',
                'applied' => false,
                'categories_applied' => [],
            ],
            'discarded' => [
                ['raw_title' => 'Ветчинный', 'reason' => 'dish_not_found', 'dates' => ['2026-08-13']],
            ],
            'observations' => [
                ['raw_title' => 'Ветчинный', 'dates' => ['2026-08-13'], 'reason' => null],
            ],
        ]);

        $this->mockDictionary($canon);
        $this->mockScope($canon);

        $this->postJson("/api/food/admin/schedule-photo/runs/{$runId}/rematch", [], $menu['headers'])
            ->assertOk()
            ->assertJsonPath('status', 'matched')
            ->assertJsonPath('match_result.matched_count', 1)
            ->assertJsonPath('match_result.matched.0.dish_name', $canon)
            ->assertJsonPath('discarded', []);
    }

    public function test_rematch_without_observations_is_conflict(): void
    {
        $menu = $this->menuManagerAuth(71_061);
        $runId = (string) Str::uuid();

        SchedulePhotoRun::query()->create([
            'id' => $runId,
            'status' => SchedulePhotoRunStatus::Matched,
            'base_url' => 'http://localhost:8083',
            'date_from' => '2026-08-13',
            'date_to' => '2026-08-19',
            'restaurant_id' => 1,
            'category_ids' => [2],
            'created_by_max_user_id' => 71_061,
            'photo_path' => '/tmp/photo.jpg',
            'match_result' => [
                'matched_count' => 0,
                'matched' => [],
                'issues' => [],
                'date_from' => '2026-08-13',
                'date_to' => '2026-08-19',
                'applied' => false,
                'categories_applied' => [],
            ],
            'discarded' => [],
        ]);

        $this->mock(SchedulePhotoCatalogScopeBuilderInterface::class, function ($mock): void {
            $mock->shouldReceive('build')->never();
        });

        $this->postJson("/api/food/admin/schedule-photo/runs/{$runId}/rematch", [], $menu['headers'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'У прогона нет наблюдений OCR для повторного сопоставления.');
    }

    public function test_rematch_rejects_run_that_is_not_matched(): void
    {
        $menu = $this->menuManagerAuth(71_062);
        $runId = (string) Str::uuid();

        SchedulePhotoRun::query()->create([
            'id' => $runId,
            'status' => SchedulePhotoRunStatus::Applying,
            'base_url' => 'http://localhost:8083',
            'date_from' => '2026-08-13',
            'date_to' => '2026-08-19',
            'restaurant_id' => 1,
            'category_ids' => [2],
            'created_by_max_user_id' => 71_062,
            'photo_path' => '/tmp/photo.jpg',
            'observations' => [
                ['raw_title' => 'Ветчинный', 'dates' => ['2026-08-13'], 'reason' => null],
            ],
        ]);

        $this->mock(SchedulePhotoCatalogScopeBuilderInterface::class, function ($mock): void {
            $mock->shouldReceive('build')->never();
        });

        $this->postJson("/api/food/admin/schedule-photo/runs/{$runId}/rematch", [], $menu['headers'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Повторное сопоставление доступно только при status=matched.');

        $run = SchedulePhotoRun::query()->findOrFail($runId);
        $this->assertSame(SchedulePhotoRunStatus::Applying, $run->status);
    }

    private function mockDictionary(string $canon): void
    {
        $this->mock(SchedulePhotoAliasDictionaryInterface::class, function ($mock) use ($canon): void {
            $mock->shouldReceive('resolveCanon')->andReturn($canon);
            $mock->shouldReceive('normalizeKey')->andReturnUsing(
                static fn (string $value): string => mb_strtolower(trim($value), 'UTF-8'),
            );
        });
    }

    private function mockScope(string $canon): void
    {
        $this->mock(SchedulePhotoCatalogScopeBuilderInterface::class, function ($mock) use ($canon): void {
            $mock->shouldReceive('build')->andReturn([
                new SchedulePhotoCatalogScopeDishDto(
                    id: 10,
                    name: $canon,
                    categoryId: 2,
                    categoryName: 'Салаты',
                ),
            ]);
        });
    }

    /**
     * @return array{user: MaxUser, headers: array<string, string>}
     */
    private function menuManagerAuth(int $maxUserId): array
    {
        return $this->asFoodOrderAdmin(
            $this->authenticateMaxUser(MaxUser::query()->create([
                'max_user_id' => $maxUserId,
                'first_name' => 'MenuManager'.$maxUserId,
            ])),
            FoodOrderAdminRole::MenuManager,
        );
    }
}
