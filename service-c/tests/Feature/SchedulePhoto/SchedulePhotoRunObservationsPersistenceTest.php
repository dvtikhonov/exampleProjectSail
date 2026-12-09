<?php

declare(strict_types=1);

namespace Tests\Feature\SchedulePhoto;

use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoRunCreateDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoRunPatchDto;
use App\Modules\SchedulePhoto\Domain\Enum\SchedulePhotoRunStatus;
use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoObservationRecord;
use App\Modules\SchedulePhoto\Domain\Repository\SchedulePhotoRunRepositoryInterface;
use App\Modules\SchedulePhoto\Infrastructure\Persistence\Eloquent\SchedulePhotoRun;
use App\Modules\SchedulePhoto\Infrastructure\Persistence\Eloquent\SchedulePhotoRunMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Feature: колонка observations на schedule_photo_runs (sail_db_testing).
 * null не восстанавливается из match_result; пустой список остаётся пустым списком.
 */
class SchedulePhotoRunObservationsPersistenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_stored_null_is_not_rebuilt_from_match_result(): void
    {
        $runId = (string) Str::uuid();
        SchedulePhotoRun::query()->create([
            'id' => $runId,
            'status' => SchedulePhotoRunStatus::Matched,
            'base_url' => 'http://localhost:8083',
            'date_from' => '2026-08-13',
            'date_to' => '2026-08-19',
            'restaurant_id' => 1,
            'category_ids' => [2],
            'created_by_max_user_id' => 71_099,
            'match_result' => $this->matchResultPayload(),
            'discarded' => [],
        ]);

        $run = $this->runs()->findById($runId);

        $this->assertNotNull($run);
        $this->assertNull($run->observations);
        $this->assertSame('Борщ', $run->matchResult?->matched[0]->rawTitle ?? null);
    }

    public function test_create_starts_without_observations(): void
    {
        $runId = (string) Str::uuid();
        $created = $this->runs()->create(new SchedulePhotoRunCreateDto(
            id: $runId,
            status: SchedulePhotoRunStatus::Pending,
            baseUrl: 'http://localhost:8083',
            dateFrom: '2026-08-13',
            dateTo: '2026-08-19',
            restaurantId: 1,
            categoryIds: [2],
            createdByMaxUserId: 71_099,
        ));

        $this->assertNull($created->observations);
        $this->assertNull(SchedulePhotoRun::query()->findOrFail($runId)->observations);
    }

    public function test_patch_writes_observations_without_touching_them_on_other_fields(): void
    {
        $runId = $this->createMatchedRun();
        $runs = $this->runs();

        $updated = $runs->update(
            $runId,
            SchedulePhotoRunPatchDto::change(observations: [
                new SchedulePhotoObservationRecord('Борщ', ['2026-08-13', '2026-08-14']),
                new SchedulePhotoObservationRecord('Хлеб', ['2026-08-14'], 'day_outside_window'),
            ]),
            [SchedulePhotoRunStatus::Matched],
        );

        $this->assertNotNull($updated);
        $this->assertCount(2, $updated->observations ?? []);
        $this->assertSame('Борщ', $updated->observations[0]->rawTitle);
        $this->assertSame(['2026-08-13', '2026-08-14'], $updated->observations[0]->dates);
        $this->assertNull($updated->observations[0]->reason);
        $this->assertSame('day_outside_window', $updated->observations[1]->reason);
        $this->assertSame('Борщ', $updated->matchResult?->matched[0]->rawTitle ?? null);

        $touched = $runs->update(
            $runId,
            SchedulePhotoRunPatchDto::change(errorMessage: 'черновик'),
            [SchedulePhotoRunStatus::Matched],
        );

        $this->assertNotNull($touched);
        $this->assertSame('черновик', $touched->errorMessage);
        $this->assertCount(2, $touched->observations ?? []);
        $this->assertSame('Хлеб', $touched->observations[1]->rawTitle);
    }

    public function test_empty_list_stays_empty_and_explicit_null_clears_the_column(): void
    {
        $runId = $this->createMatchedRun();
        $runs = $this->runs();

        $empty = $runs->update(
            $runId,
            SchedulePhotoRunPatchDto::change(observations: []),
            [SchedulePhotoRunStatus::Matched],
        );

        $this->assertNotNull($empty);
        $this->assertSame([], $empty->observations);
        $this->assertNotNull($empty->matchResult);

        $cleared = $runs->update(
            $runId,
            SchedulePhotoRunPatchDto::change(observations: null),
            [SchedulePhotoRunStatus::Matched],
        );

        $this->assertNotNull($cleared);
        $this->assertNull($cleared->observations);
        $this->assertSame('Борщ', $cleared->matchResult?->matched[0]->rawTitle ?? null);
        $this->assertNull(SchedulePhotoRun::query()->findOrFail($runId)->getRawOriginal('observations'));
    }

    public function test_mapper_drops_invalid_dates_and_blank_reason(): void
    {
        $runId = $this->createMatchedRun();
        $model = SchedulePhotoRun::query()->findOrFail($runId);
        $model->observations = [
            [
                'raw_title' => 'Суп',
                'dates' => [' 2026-08-13 ', 'nope', '2026-08-13', 1],
                'reason' => '  ',
            ],
            'bad-row',
        ];
        $model->save();

        $record = (new SchedulePhotoRunMapper)->toRecord($model->fresh());

        $this->assertCount(1, $record->observations ?? []);
        $this->assertSame('Суп', $record->observations[0]->rawTitle);
        $this->assertSame(['2026-08-13'], $record->observations[0]->dates);
        $this->assertNull($record->observations[0]->reason);
    }

    private function runs(): SchedulePhotoRunRepositoryInterface
    {
        return $this->app->make(SchedulePhotoRunRepositoryInterface::class);
    }

    private function createMatchedRun(): string
    {
        $runId = (string) Str::uuid();
        SchedulePhotoRun::query()->create([
            'id' => $runId,
            'status' => SchedulePhotoRunStatus::Matched,
            'base_url' => 'http://localhost:8083',
            'date_from' => '2026-08-13',
            'date_to' => '2026-08-19',
            'restaurant_id' => 1,
            'category_ids' => [2],
            'created_by_max_user_id' => 71_099,
            'match_result' => $this->matchResultPayload(),
            'discarded' => [],
            'observations' => null,
        ]);

        return $runId;
    }

    /**
     * @return array<string, mixed>
     */
    private function matchResultPayload(): array
    {
        return [
            'matched_count' => 1,
            'matched' => [[
                'raw_title' => 'Борщ',
                'dish_id' => 1,
                'dish_name' => 'Борщ',
                'category_id' => 2,
                'category_name' => 'Супы',
                'dates' => ['2026-08-13'],
            ]],
            'issues' => [],
            'date_from' => '2026-08-13',
            'date_to' => '2026-08-19',
            'applied' => false,
            'categories_applied' => [],
        ];
    }
}
