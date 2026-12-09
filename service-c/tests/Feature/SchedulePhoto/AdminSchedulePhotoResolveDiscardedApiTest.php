<?php

declare(strict_types=1);

namespace Tests\Feature\SchedulePhoto;

use App\Enums\Food\Review\FoodOrderAdminRole;
use App\Models\Max\MaxUser;
use App\Modules\SchedulePhoto\Application\Contract\SchedulePhotoCatalogScopeBuilderInterface;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoCatalogScopeDishDto;
use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoAliasDictionaryInterface;
use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoAliasesWriterInterface;
use App\Modules\SchedulePhoto\Domain\Enum\SchedulePhotoRunStatus;
use App\Modules\SchedulePhoto\Infrastructure\Persistence\Eloquent\SchedulePhotoRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\AuthenticatesMaxMiniAppUser;
use Tests\Support\ResetsFoodDomainTables;
use Tests\TestCase;

/**
 * Feature: POST /api/food/admin/schedule-photo/runs/{id}/resolve-discarded.
 */
class AdminSchedulePhotoResolveDiscardedApiTest extends TestCase
{
    use AuthenticatesMaxMiniAppUser;
    use RefreshDatabase;
    use ResetsFoodDomainTables;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resetFoodDomainTables();
    }

    public function test_resolves_discarded_via_alias_suggestion(): void
    {
        $menu = $this->menuManagerAuth(71_020);
        $runId = (string) Str::uuid();
        $canon = 'Салат с ветчиной (ветчина, яйцо, свежий огурец, сыр, майонез)';

        SchedulePhotoRun::query()->create([
            'id' => $runId,
            'status' => SchedulePhotoRunStatus::Matched,
            'base_url' => 'http://localhost:8083',
            'date_from' => '2026-08-13',
            'date_to' => '2026-08-19',
            'restaurant_id' => 1,
            'category_ids' => [2],
            'created_by_max_user_id' => 71_020,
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

        $this->mock(SchedulePhotoAliasDictionaryInterface::class, function ($mock) use ($canon): void {
            $mock->shouldReceive('resolveCanon')
                ->with('Ветчинный')
                ->andReturn($canon);
            $mock->shouldReceive('normalizeKey')->andReturnUsing(
                static fn (string $v): string => mb_strtolower(trim($v), 'UTF-8'),
            );
        });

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

        $this->postJson("/api/food/admin/schedule-photo/runs/{$runId}/resolve-discarded", [
            'raw_title' => 'Ветчинный',
            'dates' => ['2026-08-13'],
        ], $menu['headers'])
            ->assertOk()
            ->assertJsonPath('status', 'matched')
            ->assertJsonPath('match_result.matched_count', 1)
            ->assertJsonPath('discarded', []);
    }

    public function test_requires_dish_name_when_alias_missing(): void
    {
        $menu = $this->menuManagerAuth(71_021);
        $runId = (string) Str::uuid();

        SchedulePhotoRun::query()->create([
            'id' => $runId,
            'status' => SchedulePhotoRunStatus::Matched,
            'base_url' => 'http://localhost:8083',
            'date_from' => '2026-08-13',
            'date_to' => '2026-08-19',
            'restaurant_id' => 1,
            'category_ids' => [2],
            'created_by_max_user_id' => 71_021,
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
                ['raw_title' => 'хз', 'reason' => 'dish_not_found'],
            ],
            'observations' => [
                ['raw_title' => 'хз', 'dates' => ['2026-08-13'], 'reason' => null],
            ],
        ]);

        $this->mock(SchedulePhotoAliasDictionaryInterface::class, function ($mock): void {
            $mock->shouldReceive('resolveCanon')->andReturn(null);
            $mock->shouldReceive('normalizeKey')->andReturnUsing(
                static fn (string $v): string => mb_strtolower(trim($v), 'UTF-8'),
            );
        });

        $this->mock(SchedulePhotoCatalogScopeBuilderInterface::class, function ($mock): void {
            $mock->shouldReceive('build')->andReturn([
                new SchedulePhotoCatalogScopeDishDto(
                    id: 10,
                    name: 'Пюре',
                    categoryId: 2,
                    categoryName: 'Гарнир',
                ),
            ]);
        });

        $this->mock(SchedulePhotoAliasesWriterInterface::class, function ($mock): void {
            $mock->shouldReceive('upsertPair')->never();
        });

        $this->postJson("/api/food/admin/schedule-photo/runs/{$runId}/resolve-discarded", [
            'raw_title' => 'хз',
            'dates' => ['2026-08-13'],
        ], $menu['headers'])
            ->assertUnprocessable()
            ->assertJsonPath('message', fn ($message): bool => is_string($message)
                && str_contains($message, 'Нет канона'));
    }

    public function test_saves_alias_when_dish_selected_manually(): void
    {
        $menu = $this->menuManagerAuth(71_022);
        $runId = (string) Str::uuid();
        $canon = 'Пюре';

        SchedulePhotoRun::query()->create([
            'id' => $runId,
            'status' => SchedulePhotoRunStatus::Matched,
            'base_url' => 'http://localhost:8083',
            'date_from' => '2026-08-13',
            'date_to' => '2026-08-19',
            'restaurant_id' => 1,
            'category_ids' => [2],
            'created_by_max_user_id' => 71_022,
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
                ['raw_title' => 'пюрэшка', 'reason' => 'dish_not_found', 'dates' => ['2026-08-13']],
            ],
            'observations' => [
                ['raw_title' => 'пюрэшка', 'dates' => ['2026-08-13'], 'reason' => null],
            ],
        ]);

        $canonForRetrieval = null;
        $this->mock(SchedulePhotoAliasDictionaryInterface::class, function ($mock) use (&$canonForRetrieval): void {
            $mock->shouldReceive('resolveCanon')->andReturnUsing(
                static function () use (&$canonForRetrieval): ?string {
                    return $canonForRetrieval;
                },
            );
            $mock->shouldReceive('normalizeKey')->andReturnUsing(
                static fn (string $v): string => mb_strtolower(trim($v), 'UTF-8'),
            );
        });

        $this->mock(SchedulePhotoAliasesWriterInterface::class, function ($mock) use (&$canonForRetrieval, $canon): void {
            $mock->shouldReceive('upsertPair')
                ->once()
                ->with('пюрэшка', $canon)
                ->andReturnUsing(function () use (&$canonForRetrieval, $canon): bool {
                    $canonForRetrieval = $canon;

                    return true;
                });
        });

        $this->mock(SchedulePhotoCatalogScopeBuilderInterface::class, function ($mock) use ($canon): void {
            $mock->shouldReceive('build')->andReturn([
                new SchedulePhotoCatalogScopeDishDto(
                    id: 10,
                    name: $canon,
                    categoryId: 2,
                    categoryName: 'Гарнир',
                ),
            ]);
        });

        $this->postJson("/api/food/admin/schedule-photo/runs/{$runId}/resolve-discarded", [
            'raw_title' => 'пюрэшка',
            'dates' => ['2026-08-13'],
            'dish_name' => $canon,
        ], $menu['headers'])
            ->assertOk()
            ->assertJsonPath('status', 'matched')
            ->assertJsonPath('discarded', []);
    }

    public function test_upserts_alias_when_existing_out_of_scope(): void
    {
        $menu = $this->menuManagerAuth(71_025);
        $runId = (string) Str::uuid();
        $ocr = 'Курица с черносливом';
        $oldCanon = 'Куриное филе с черносливом';
        $newCanon = 'Салат с курицей и черносливом';

        SchedulePhotoRun::query()->create([
            'id' => $runId,
            'status' => SchedulePhotoRunStatus::Matched,
            'base_url' => 'http://localhost:8083',
            'date_from' => '2026-08-13',
            'date_to' => '2026-08-19',
            'restaurant_id' => 1,
            'category_ids' => [2],
            'created_by_max_user_id' => 71_025,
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
                ['raw_title' => $ocr, 'reason' => 'dish_not_found', 'dates' => ['2026-08-13']],
                ['raw_title' => 'курица с черносливом', 'reason' => 'dish_not_found', 'dates' => ['2026-08-14']],
            ],
            'observations' => [
                ['raw_title' => $ocr, 'dates' => ['2026-08-13'], 'reason' => null],
                ['raw_title' => 'курица с черносливом', 'dates' => ['2026-08-14'], 'reason' => null],
            ],
        ]);

        $canonForRetrieval = $oldCanon;
        $this->mock(SchedulePhotoAliasDictionaryInterface::class, function ($mock) use (&$canonForRetrieval): void {
            $mock->shouldReceive('resolveCanon')->andReturnUsing(
                static function () use (&$canonForRetrieval): ?string {
                    return $canonForRetrieval;
                },
            );
            $mock->shouldReceive('normalizeKey')->andReturnUsing(
                static fn (string $v): string => mb_strtolower(trim($v), 'UTF-8'),
            );
        });

        $this->mock(SchedulePhotoAliasesWriterInterface::class, function ($mock) use (&$canonForRetrieval, $ocr, $newCanon): void {
            $mock->shouldReceive('upsertPair')
                ->once()
                ->with($ocr, $newCanon)
                ->andReturnUsing(function () use (&$canonForRetrieval, $newCanon): bool {
                    $canonForRetrieval = $newCanon;

                    return true;
                });
        });

        $this->mock(SchedulePhotoCatalogScopeBuilderInterface::class, function ($mock) use ($newCanon): void {
            $mock->shouldReceive('build')->andReturn([
                new SchedulePhotoCatalogScopeDishDto(
                    id: 20,
                    name: $newCanon,
                    categoryId: 2,
                    categoryName: 'Салаты',
                ),
            ]);
        });

        $this->postJson("/api/food/admin/schedule-photo/runs/{$runId}/resolve-discarded", [
            'raw_title' => $ocr,
            'dates' => ['2026-08-13'],
            'dish_name' => $newCanon,
        ], $menu['headers'])
            ->assertOk()
            ->assertJsonPath('discarded', [])
            ->assertJsonPath('match_result.matched_count', 1)
            ->assertJsonPath('match_result.matched.0.dates', ['2026-08-13', '2026-08-14']);
    }

    public function test_resolve_rejects_whole_window_when_photo_dates_missing(): void
    {
        $menu = $this->menuManagerAuth(71_024);
        $runId = (string) Str::uuid();

        SchedulePhotoRun::query()->create([
            'id' => $runId,
            'status' => SchedulePhotoRunStatus::Matched,
            'base_url' => 'http://localhost:8083',
            'date_from' => '2026-08-13',
            'date_to' => '2026-08-19',
            'restaurant_id' => 1,
            'category_ids' => [2],
            'created_by_max_user_id' => 71_024,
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
                ['raw_title' => 'пюрэшка', 'reason' => 'dish_not_found'],
            ],
        ]);

        $this->mock(SchedulePhotoAliasDictionaryInterface::class, function ($mock): void {
            $mock->shouldReceive('resolveCanon')->andReturn(null);
            $mock->shouldReceive('normalizeKey')->andReturnUsing(
                static fn (string $v): string => mb_strtolower(trim($v), 'UTF-8'),
            );
        });

        $this->mock(SchedulePhotoCatalogScopeBuilderInterface::class, function ($mock): void {
            $mock->shouldReceive('build')->andReturn([
                new SchedulePhotoCatalogScopeDishDto(
                    id: 10,
                    name: 'Пюре',
                    categoryId: 2,
                    categoryName: 'Гарнир',
                ),
            ]);
        });

        $this->mock(SchedulePhotoAliasesWriterInterface::class, function ($mock): void {
            $mock->shouldReceive('upsertPair')->never();
        });

        $this->postJson("/api/food/admin/schedule-photo/runs/{$runId}/resolve-discarded", [
            'raw_title' => 'пюрэшка',
            'dates' => [
                '2026-08-13',
                '2026-08-14',
                '2026-08-15',
                '2026-08-16',
                '2026-08-17',
                '2026-08-18',
                '2026-08-19',
            ],
            'dish_name' => 'Пюре',
        ], $menu['headers'])
            ->assertUnprocessable()
            ->assertJsonPath('message', fn ($message): bool => is_string($message)
                && str_contains($message, 'день заголовка'));
    }

    public function test_resolve_keeps_photo_dates_when_request_sends_whole_window(): void
    {
        $menu = $this->menuManagerAuth(71_023);
        $runId = (string) Str::uuid();
        $canon = 'Пюре';

        SchedulePhotoRun::query()->create([
            'id' => $runId,
            'status' => SchedulePhotoRunStatus::Matched,
            'base_url' => 'http://localhost:8083',
            'date_from' => '2026-08-13',
            'date_to' => '2026-08-19',
            'restaurant_id' => 1,
            'category_ids' => [2],
            'created_by_max_user_id' => 71_023,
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
                [
                    'raw_title' => 'пюрэшка',
                    'reason' => 'dish_not_found',
                    'dates' => ['2026-08-15'],
                ],
            ],
            'observations' => [
                ['raw_title' => 'пюрэшка', 'dates' => ['2026-08-15'], 'reason' => null],
            ],
        ]);

        $canonForRetrieval = null;
        $this->mock(SchedulePhotoAliasDictionaryInterface::class, function ($mock) use (&$canonForRetrieval): void {
            $mock->shouldReceive('resolveCanon')->andReturnUsing(
                static function () use (&$canonForRetrieval): ?string {
                    return $canonForRetrieval;
                },
            );
            $mock->shouldReceive('normalizeKey')->andReturnUsing(
                static fn (string $v): string => mb_strtolower(trim($v), 'UTF-8'),
            );
        });

        $this->mock(SchedulePhotoAliasesWriterInterface::class, function ($mock) use (&$canonForRetrieval, $canon): void {
            $mock->shouldReceive('upsertPair')
                ->once()
                ->with('пюрэшка', $canon)
                ->andReturnUsing(function () use (&$canonForRetrieval, $canon): bool {
                    $canonForRetrieval = $canon;

                    return true;
                });
        });

        $this->mock(SchedulePhotoCatalogScopeBuilderInterface::class, function ($mock) use ($canon): void {
            $mock->shouldReceive('build')->andReturn([
                new SchedulePhotoCatalogScopeDishDto(
                    id: 10,
                    name: $canon,
                    categoryId: 2,
                    categoryName: 'Гарнир',
                ),
            ]);
        });

        $this->postJson("/api/food/admin/schedule-photo/runs/{$runId}/resolve-discarded", [
            'raw_title' => 'пюрэшка',
            'dates' => [
                '2026-08-13',
                '2026-08-14',
                '2026-08-15',
                '2026-08-16',
                '2026-08-17',
                '2026-08-18',
                '2026-08-19',
            ],
            'dish_name' => $canon,
        ], $menu['headers'])
            ->assertOk()
            ->assertJsonPath('match_result.matched.0.dates', ['2026-08-15']);
    }

    public function test_alias_writer_failure_does_not_start_rematch(): void
    {
        $menu = $this->menuManagerAuth(71_027);
        $runId = (string) Str::uuid();
        $canon = 'Пюре';

        SchedulePhotoRun::query()->create([
            'id' => $runId,
            'status' => SchedulePhotoRunStatus::Matched,
            'base_url' => 'http://localhost:8083',
            'date_from' => '2026-08-13',
            'date_to' => '2026-08-19',
            'restaurant_id' => 1,
            'category_ids' => [2],
            'created_by_max_user_id' => 71_027,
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
                ['raw_title' => 'пюрэшка', 'reason' => 'dish_not_found', 'dates' => ['2026-08-13']],
            ],
            'observations' => [
                ['raw_title' => 'пюрэшка', 'dates' => ['2026-08-13'], 'reason' => null],
            ],
        ]);

        $this->mock(SchedulePhotoAliasDictionaryInterface::class, function ($mock): void {
            $mock->shouldReceive('resolveCanon')->andReturn(null);
            $mock->shouldReceive('normalizeKey')->andReturnUsing(
                static fn (string $v): string => mb_strtolower(trim($v), 'UTF-8'),
            );
        });

        $this->mock(SchedulePhotoAliasesWriterInterface::class, function ($mock) use ($canon): void {
            $mock->shouldReceive('upsertPair')
                ->once()
                ->with('пюрэшка', $canon)
                ->andThrow(new \RuntimeException('disk full'));
        });

        $this->mock(SchedulePhotoCatalogScopeBuilderInterface::class, function ($mock) use ($canon): void {
            $mock->shouldReceive('build')->andReturn([
                new SchedulePhotoCatalogScopeDishDto(
                    id: 10,
                    name: $canon,
                    categoryId: 2,
                    categoryName: 'Гарнир',
                ),
            ]);
        });

        $this->postJson("/api/food/admin/schedule-photo/runs/{$runId}/resolve-discarded", [
            'raw_title' => 'пюрэшка',
            'dates' => ['2026-08-13'],
            'dish_name' => $canon,
        ], $menu['headers'])
            ->assertStatus(500)
            ->assertJsonPath('message', fn ($message): bool => is_string($message)
                && str_contains($message, 'Не удалось сохранить пару')
                && str_contains($message, 'disk full'));

        $run = SchedulePhotoRun::query()->findOrFail($runId);
        $this->assertSame(SchedulePhotoRunStatus::Matched, $run->status);
        $this->assertSame(0, $run->match_result['matched_count'] ?? null);
        $this->assertSame('пюрэшка', $run->discarded[0]['raw_title'] ?? null);
    }

    public function test_does_not_write_alias_when_canon_is_outside_scope(): void
    {
        $menu = $this->menuManagerAuth(71_026);
        $runId = (string) Str::uuid();

        SchedulePhotoRun::query()->create([
            'id' => $runId,
            'status' => SchedulePhotoRunStatus::Matched,
            'base_url' => 'http://localhost:8083',
            'date_from' => '2026-08-13',
            'date_to' => '2026-08-19',
            'restaurant_id' => 1,
            'category_ids' => [2],
            'created_by_max_user_id' => 71_026,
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
                ['raw_title' => 'пюрэшка', 'reason' => 'dish_not_found', 'dates' => ['2026-08-13']],
            ],
            'observations' => [
                ['raw_title' => 'пюрэшка', 'dates' => ['2026-08-13'], 'reason' => null],
            ],
        ]);

        $this->mock(SchedulePhotoAliasDictionaryInterface::class, function ($mock): void {
            $mock->shouldReceive('resolveCanon')->andReturn(null);
            $mock->shouldReceive('normalizeKey')->andReturnUsing(
                static fn (string $v): string => mb_strtolower(trim($v), 'UTF-8'),
            );
        });

        $this->mock(SchedulePhotoAliasesWriterInterface::class, function ($mock): void {
            $mock->shouldReceive('upsertPair')->never();
        });

        $this->mock(SchedulePhotoCatalogScopeBuilderInterface::class, function ($mock): void {
            $mock->shouldReceive('build')->andReturn([
                new SchedulePhotoCatalogScopeDishDto(
                    id: 10,
                    name: 'Гречка',
                    categoryId: 2,
                    categoryName: 'Гарнир',
                ),
            ]);
        });

        $this->postJson("/api/food/admin/schedule-photo/runs/{$runId}/resolve-discarded", [
            'raw_title' => 'пюрэшка',
            'dates' => ['2026-08-13'],
            'dish_name' => 'Пюре',
        ], $menu['headers'])
            ->assertUnprocessable()
            ->assertJsonPath('message', fn ($message): bool => is_string($message)
                && str_contains($message, 'нет в выбранных категориях'));

        $run = SchedulePhotoRun::query()->findOrFail($runId);
        $this->assertSame('пюрэшка', $run->discarded[0]['raw_title'] ?? null);
        $this->assertSame(0, $run->match_result['matched_count'] ?? null);
    }

    public function test_resolve_without_observations_is_conflict_and_does_not_write_alias(): void
    {
        $menu = $this->menuManagerAuth(71_028);
        $runId = (string) Str::uuid();

        SchedulePhotoRun::query()->create([
            'id' => $runId,
            'status' => SchedulePhotoRunStatus::Matched,
            'base_url' => 'http://localhost:8083',
            'date_from' => '2026-08-13',
            'date_to' => '2026-08-19',
            'restaurant_id' => 1,
            'category_ids' => [2],
            'created_by_max_user_id' => 71_028,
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
                ['raw_title' => 'пюрэшка', 'reason' => 'dish_not_found', 'dates' => ['2026-08-13']],
            ],
        ]);

        $this->mock(SchedulePhotoAliasDictionaryInterface::class, function ($mock): void {
            $mock->shouldReceive('resolveCanon')->andReturn('Пюре');
            $mock->shouldReceive('normalizeKey')->andReturnUsing(
                static fn (string $v): string => mb_strtolower(trim($v), 'UTF-8'),
            );
        });

        $this->mock(SchedulePhotoAliasesWriterInterface::class, function ($mock): void {
            $mock->shouldReceive('upsertPair')->never();
        });

        $this->mock(SchedulePhotoCatalogScopeBuilderInterface::class, function ($mock): void {
            $mock->shouldReceive('build')->never();
        });

        $this->postJson("/api/food/admin/schedule-photo/runs/{$runId}/resolve-discarded", [
            'raw_title' => 'пюрэшка',
            'dates' => ['2026-08-13'],
            'dish_name' => 'Пюре',
        ], $menu['headers'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'У прогона нет наблюдений OCR для повторного сопоставления.');
    }

    public function test_writes_manual_dates_into_observation_before_rematch(): void
    {
        $menu = $this->menuManagerAuth(71_029);
        $runId = (string) Str::uuid();
        $canon = 'Пюре';

        SchedulePhotoRun::query()->create([
            'id' => $runId,
            'status' => SchedulePhotoRunStatus::Matched,
            'base_url' => 'http://localhost:8083',
            'date_from' => '2026-08-13',
            'date_to' => '2026-08-19',
            'restaurant_id' => 1,
            'category_ids' => [2],
            'created_by_max_user_id' => 71_029,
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
                ['raw_title' => 'пюрэшка', 'reason' => 'dish_not_found'],
            ],
            'observations' => [
                ['raw_title' => 'пюрэшка', 'dates' => [], 'reason' => null],
            ],
        ]);

        $canonForRetrieval = null;
        $this->mock(SchedulePhotoAliasDictionaryInterface::class, function ($mock) use (&$canonForRetrieval): void {
            $mock->shouldReceive('resolveCanon')->andReturnUsing(
                static function () use (&$canonForRetrieval): ?string {
                    return $canonForRetrieval;
                },
            );
            $mock->shouldReceive('normalizeKey')->andReturnUsing(
                static fn (string $v): string => mb_strtolower(trim($v), 'UTF-8'),
            );
        });

        $this->mock(SchedulePhotoAliasesWriterInterface::class, function ($mock) use (&$canonForRetrieval, $canon): void {
            $mock->shouldReceive('upsertPair')
                ->once()
                ->with('пюрэшка', $canon)
                ->andReturnUsing(function () use (&$canonForRetrieval, $canon): bool {
                    $canonForRetrieval = $canon;

                    return true;
                });
        });

        $this->mock(SchedulePhotoCatalogScopeBuilderInterface::class, function ($mock) use ($canon): void {
            $mock->shouldReceive('build')->andReturn([
                new SchedulePhotoCatalogScopeDishDto(
                    id: 10,
                    name: $canon,
                    categoryId: 2,
                    categoryName: 'Гарнир',
                ),
            ]);
        });

        $this->postJson("/api/food/admin/schedule-photo/runs/{$runId}/resolve-discarded", [
            'raw_title' => 'пюрэшка',
            'dates' => ['2026-08-16'],
            'dish_name' => $canon,
        ], $menu['headers'])
            ->assertOk()
            ->assertJsonPath('match_result.matched.0.dates', ['2026-08-16'])
            ->assertJsonPath('discarded', []);

        $run = SchedulePhotoRun::query()->findOrFail($runId);
        $this->assertSame(['2026-08-16'], $run->observations[0]['dates'] ?? null);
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
