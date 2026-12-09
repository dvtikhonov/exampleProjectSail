<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\SchedulePhoto;

use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoRunPatchDto;
use App\Modules\SchedulePhoto\Domain\Enum\SchedulePhotoRunStatus;
use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoObservationRecord;
use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoRunRecord;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Unit: observations в patch DTO (has*) и в domain-record.
 * null не схлопывается с «поле не передано» и не подменяется пустым списком.
 */
final class SchedulePhotoRunObservationsTest extends TestCase
{
    #[Test]
    public function omitted_observations_are_not_part_of_the_patch(): void
    {
        $patch = SchedulePhotoRunPatchDto::change(
            status: SchedulePhotoRunStatus::Matched,
        );

        $this->assertTrue($patch->hasStatus());
        $this->assertFalse($patch->hasObservations());
        $this->assertNull($patch->observations);
        $this->assertFalse($patch->isEmpty());
    }

    #[Test]
    public function explicit_null_observations_differ_from_an_omitted_field(): void
    {
        $patch = SchedulePhotoRunPatchDto::change(observations: null);

        $this->assertTrue($patch->hasObservations());
        $this->assertNull($patch->observations);
        $this->assertFalse($patch->hasStatus());
        $this->assertFalse($patch->hasDiscarded());
        $this->assertFalse($patch->isEmpty());
    }

    #[Test]
    public function observation_list_stays_on_the_patch(): void
    {
        $row = new SchedulePhotoObservationRecord('Борщ', ['2026-08-13'], 'day_outside_window');
        $patch = SchedulePhotoRunPatchDto::change(observations: [$row]);

        $this->assertTrue($patch->hasObservations());
        $this->assertSame([$row], $patch->observations);
    }

    #[Test]
    public function record_to_array_keeps_null_observations_and_serializes_rows(): void
    {
        $bare = $this->record();
        $this->assertNull($bare->observations);
        $this->assertNull($bare->toArray()['observations']);

        $withRows = $this->record(observations: [
            new SchedulePhotoObservationRecord('Борщ', ['2026-08-13']),
        ]);

        $this->assertSame([
            [
                'raw_title' => 'Борщ',
                'dates' => ['2026-08-13'],
                'reason' => null,
            ],
        ], $withRows->toArray()['observations']);
    }

    /**
     * @param  list<SchedulePhotoObservationRecord>|null  $observations
     */
    private function record(?array $observations = null): SchedulePhotoRunRecord
    {
        return new SchedulePhotoRunRecord(
            id: '44444444-4444-4444-8444-444444444444',
            status: SchedulePhotoRunStatus::Matched,
            baseUrl: 'http://localhost:8083',
            dateFrom: '2026-08-13',
            dateTo: '2026-08-19',
            restaurantId: 1,
            categoryIds: [2],
            createdByMaxUserId: 42,
            observations: $observations,
        );
    }
}
