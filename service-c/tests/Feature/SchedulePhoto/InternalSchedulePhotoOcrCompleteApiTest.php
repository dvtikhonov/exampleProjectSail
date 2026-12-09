<?php

declare(strict_types=1);

namespace Tests\Feature\SchedulePhoto;

use App\Modules\SchedulePhoto\Application\Contract\SchedulePhotoCatalogScopeBuilderInterface;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoCatalogScopeDishDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoScheduleResultDto;
use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoAliasDictionaryCacheInterface;
use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoAliasDictionaryInterface;
use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoAliasesReaderInterface;
use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoPhotoTextClientInterface;
use App\Modules\SchedulePhoto\Domain\Enum\SchedulePhotoRunStatus;
use App\Modules\SchedulePhoto\Domain\Exception\SchedulePhotoDomainException;
use App\Modules\SchedulePhoto\Infrastructure\Dictionary\MarkdownSchedulePhotoAliasDictionary;
use App\Modules\SchedulePhoto\Infrastructure\Persistence\Eloquent\SchedulePhotoRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Feature: POST /api/food/internal/schedule-photo/ocr-complete.
 */
class InternalSchedulePhotoOcrCompleteApiTest extends TestCase
{
    use RefreshDatabase;

    private const string ENDPOINT = '/api/food/internal/schedule-photo/ocr-complete';

    private const string SECRET = 'schedule-photo-test-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'schedule_photo.capture_secret' => self::SECRET,
        ]);
    }

    public function test_rejects_without_secret(): void
    {
        $this->postJson(self::ENDPOINT, [
            'run_id' => (string) Str::uuid(),
            'error' => 'x',
        ])->assertUnauthorized();
    }

    public function test_success_callback_runs_matcher(): void
    {
        $runId = (string) Str::uuid();
        SchedulePhotoRun::query()->create([
            'id' => $runId,
            'status' => SchedulePhotoRunStatus::OcrRunning,
            'base_url' => 'http://localhost:8083',
            'date_from' => '2026-08-13',
            'date_to' => '2026-08-19',
            'restaurant_id' => 1,
            'category_ids' => [2],
            'created_by_max_user_id' => 1,
            'photo_path' => '/tmp/photo.jpg',
            'discarded' => [],
        ]);

        $this->mock(SchedulePhotoPhotoTextClientInterface::class, function ($mock): void {
            $mock->shouldReceive('match')->once()->andReturn(new SchedulePhotoScheduleResultDto(
                matchedCount: 0,
                matched: [],
                issues: [],
                dateFrom: '2026-08-13',
                dateTo: '2026-08-19',
            ));
        });

        $this->postJson(self::ENDPOINT, [
            'run_id' => $runId,
            'entries' => [
                ['raw_title' => 'Пюре', 'dates' => ['2026-08-13']],
            ],
            'discarded' => [
                [
                    'raw_title' => 'хз',
                    'reason' => 'dish_not_found',
                    'dates' => ['2026-08-14'],
                ],
            ],
        ], [
            'X-Schedule-Photo-Capture-Secret' => self::SECRET,
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('run.status', 'matched');

        $this->assertDatabaseHas('schedule_photo_runs', [
            'id' => $runId,
            'status' => 'matched',
        ]);

        $stored = SchedulePhotoRun::query()->findOrFail($runId);
        $this->assertSame('хз', $stored->discarded[0]['raw_title'] ?? null);
        $this->assertSame(['2026-08-14'], $stored->discarded[0]['dates'] ?? null);
        $this->assertNull($stored->observations);
    }

    public function test_observations_callback_matches_alias_inside_scope(): void
    {
        $runId = (string) Str::uuid();
        $this->createRunningRun($runId);
        $aliases = $this->useAliasDictionary(<<<'MD'
| OCR | Канон |
|-----|-------|
| Ветчинный | Салат с ветчиной |
MD);

        try {
            $this->mock(SchedulePhotoCatalogScopeBuilderInterface::class, function ($mock): void {
                $mock->shouldReceive('build')->once()->andReturn([
                    new SchedulePhotoCatalogScopeDishDto(10, 'Салат с ветчиной', 2, 'Салаты'),
                    new SchedulePhotoCatalogScopeDishDto(1, 'Борщ', 4, 'Супы'),
                    new SchedulePhotoCatalogScopeDishDto(2, 'Борщ', 9, 'Обед'),
                ]);
            });
            $this->mock(SchedulePhotoPhotoTextClientInterface::class, function ($mock): void {
                $mock->shouldReceive('match')->never();
            });

            $this->postJson(self::ENDPOINT, [
                'run_id' => $runId,
                'observations' => [
                    ['raw_title' => 'Ветчинный', 'dates' => ['2026-08-14']],
                    ['raw_title' => 'Ветчинный', 'dates' => ['2026-08-13']],
                    ['raw_title' => 'непонятное', 'dates' => ['2026-08-15']],
                    ['raw_title' => 'борщ', 'dates' => ['2026-08-16']],
                    [
                        'raw_title' => 'Суп',
                        'dates' => ['2026-08-01'],
                        'reason' => 'out_of_window',
                    ],
                ],
            ], [
                'X-Schedule-Photo-Capture-Secret' => self::SECRET,
            ])
                ->assertOk()
                ->assertJsonPath('run.status', 'matched')
                ->assertJsonPath('run.match_result.matched_count', 1)
                ->assertJsonPath('run.match_result.matched.0.dish_name', 'Салат с ветчиной')
                ->assertJsonPath('run.match_result.matched.0.dish_id', 10)
                ->assertJsonPath('run.match_result.matched.0.dates', ['2026-08-13', '2026-08-14'])
                ->assertJsonPath('run.match_result.issues.0.raw_title', 'непонятное')
                ->assertJsonPath('run.match_result.issues.0.code', 'dish_not_found')
                ->assertJsonPath('run.match_result.issues.1.raw_title', 'борщ')
                ->assertJsonPath('run.match_result.issues.1.code', 'dish_ambiguous');

            $stored = SchedulePhotoRun::query()->findOrFail($runId);
            $this->assertCount(5, $stored->observations);
            $this->assertSame('Ветчинный', $stored->observations[0]['raw_title'] ?? null);
            $reasons = [];
            foreach ($stored->discarded as $row) {
                $reasons[$row['raw_title']] = $row['reason'];
            }
            $this->assertSame([
                'непонятное' => 'dish_not_found',
                'борщ' => 'dish_ambiguous',
                'Суп' => 'out_of_window',
            ], $reasons);
            $issueTitles = array_map(
                static fn (array $issue): string => (string) ($issue['raw_title'] ?? ''),
                $stored->match_result['issues'] ?? [],
            );
            $this->assertNotContains('Суп', $issueTitles);
        } finally {
            @unlink($aliases);
        }
    }

    public function test_observations_callback_marks_failed_when_scope_cannot_be_built(): void
    {
        $runId = (string) Str::uuid();
        $this->createRunningRun($runId);

        $this->mock(SchedulePhotoCatalogScopeBuilderInterface::class, function ($mock): void {
            $mock->shouldReceive('build')->once()->andThrow(
                new SchedulePhotoDomainException('Ресторан не найден на выбранном сервере.', 422),
            );
        });
        $this->mock(SchedulePhotoPhotoTextClientInterface::class, function ($mock): void {
            $mock->shouldReceive('match')->never();
        });

        $this->postJson(self::ENDPOINT, [
            'run_id' => $runId,
            'observations' => [
                ['raw_title' => 'Ветчинный', 'dates' => ['2026-08-13']],
            ],
        ], [
            'X-Schedule-Photo-Capture-Secret' => self::SECRET,
        ])
            ->assertStatus(200)
            ->assertJsonPath('run.status', 'failed')
            ->assertJsonPath('run.error_message', 'Ресторан не найден на выбранном сервере.');

        $stored = SchedulePhotoRun::query()->findOrFail($runId);
        $this->assertSame('Ветчинный', $stored->observations[0]['raw_title'] ?? null);
        $this->assertDatabaseHas('schedule_photo_runs', [
            'id' => $runId,
            'status' => 'failed',
        ]);
    }

    public function test_error_callback_marks_failed(): void
    {
        $runId = (string) Str::uuid();
        SchedulePhotoRun::query()->create([
            'id' => $runId,
            'status' => SchedulePhotoRunStatus::OcrRunning,
            'base_url' => 'http://localhost:8083',
            'date_from' => '2026-08-13',
            'date_to' => '2026-08-19',
            'restaurant_id' => 1,
            'category_ids' => [2],
            'created_by_max_user_id' => 1,
            'photo_path' => '/tmp/photo.jpg',
            'discarded' => [],
        ]);

        $this->postJson(self::ENDPOINT, [
            'run_id' => $runId,
            'error' => 'llm timeout',
        ], [
            'X-Schedule-Photo-Capture-Secret' => self::SECRET,
        ])
            ->assertOk()
            ->assertJsonPath('run.status', 'failed')
            ->assertJsonPath('run.error_message', 'llm timeout');
    }

    public function test_rejects_duplicate_discarded_raw_titles(): void
    {
        $runId = (string) Str::uuid();
        SchedulePhotoRun::query()->create([
            'id' => $runId,
            'status' => SchedulePhotoRunStatus::OcrRunning,
            'base_url' => 'http://localhost:8083',
            'date_from' => '2026-08-13',
            'date_to' => '2026-08-19',
            'restaurant_id' => 1,
            'category_ids' => [2],
            'created_by_max_user_id' => 1,
            'photo_path' => '/tmp/photo.jpg',
            'discarded' => [],
        ]);

        $this->postJson(self::ENDPOINT, [
            'run_id' => $runId,
            'entries' => [],
            'discarded' => [
                ['raw_title' => 'пюрэшка', 'reason' => 'dish_not_found', 'dates' => ['2026-08-13']],
                ['raw_title' => 'пюрэшка', 'reason' => 'low_confidence', 'dates' => ['2026-08-14']],
            ],
        ], [
            'X-Schedule-Photo-Capture-Secret' => self::SECRET,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['discarded.1.raw_title']);

        $this->assertDatabaseHas('schedule_photo_runs', [
            'id' => $runId,
            'status' => 'ocr_running',
        ]);
    }

    public function test_allows_empty_entries_array(): void
    {
        $runId = (string) Str::uuid();
        SchedulePhotoRun::query()->create([
            'id' => $runId,
            'status' => SchedulePhotoRunStatus::OcrRunning,
            'base_url' => 'http://localhost:8083',
            'date_from' => '2026-08-13',
            'date_to' => '2026-08-19',
            'restaurant_id' => 1,
            'category_ids' => [2],
            'created_by_max_user_id' => 1,
            'photo_path' => '/tmp/photo.jpg',
            'discarded' => [],
        ]);

        $this->mock(SchedulePhotoPhotoTextClientInterface::class, function ($mock): void {
            $mock->shouldReceive('match')->once()->andReturn(new SchedulePhotoScheduleResultDto(
                matchedCount: 0,
                matched: [],
                issues: [],
                dateFrom: '2026-08-13',
                dateTo: '2026-08-19',
            ));
        });

        $this->postJson(self::ENDPOINT, [
            'run_id' => $runId,
            'entries' => [],
        ], [
            'X-Schedule-Photo-Capture-Secret' => self::SECRET,
        ])->assertOk()->assertJsonPath('run.status', 'matched');
    }

    private function createRunningRun(string $runId): void
    {
        SchedulePhotoRun::query()->create([
            'id' => $runId,
            'status' => SchedulePhotoRunStatus::OcrRunning,
            'base_url' => 'http://localhost:8083',
            'date_from' => '2026-08-13',
            'date_to' => '2026-08-19',
            'restaurant_id' => 1,
            'category_ids' => [2],
            'created_by_max_user_id' => 1,
            'photo_path' => '/tmp/photo.jpg',
            'discarded' => [],
        ]);
    }

    /**
     * Подменяет словарь алиасов на временный markdown до первого разрешения в запросе.
     */
    private function useAliasDictionary(string $markdown): string
    {
        $path = tempnam(sys_get_temp_dir(), 'aliases');
        $this->assertNotFalse($path);
        file_put_contents($path, $markdown);
        config(['schedule_photo.aliases_path' => $path]);
        $this->app->forgetInstance(MarkdownSchedulePhotoAliasDictionary::class);
        $this->app->forgetInstance(SchedulePhotoAliasDictionaryInterface::class);
        $this->app->forgetInstance(SchedulePhotoAliasDictionaryCacheInterface::class);
        $this->app->forgetInstance(SchedulePhotoAliasesReaderInterface::class);

        return $path;
    }
}
