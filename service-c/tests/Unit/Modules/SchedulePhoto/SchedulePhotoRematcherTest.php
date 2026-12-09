<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\SchedulePhoto;

use App\Modules\SchedulePhoto\Application\Contract\SchedulePhotoCatalogScopeBuilderInterface;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoCatalogScopeDishDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoRunPatchDto;
use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoAliasesReaderInterface;
use App\Modules\SchedulePhoto\Application\UseCase\Rematch\SchedulePhotoRematcher;
use App\Modules\SchedulePhoto\Application\UseCase\Start\SchedulePhotoRunAccess;
use App\Modules\SchedulePhoto\Domain\Enum\SchedulePhotoMatchIssueCode;
use App\Modules\SchedulePhoto\Domain\Enum\SchedulePhotoRunStatus;
use App\Modules\SchedulePhoto\Domain\Exception\SchedulePhotoDomainException;
use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoObservationRecord;
use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoRunRecord;
use App\Modules\SchedulePhoto\Domain\Repository\SchedulePhotoRunRepositoryInterface;
use App\Modules\SchedulePhoto\Domain\Service\SchedulePhotoLineRetriever;
use App\Modules\SchedulePhoto\Domain\Service\SchedulePhotoObservationAggregator;
use App\Modules\SchedulePhoto\Domain\Service\SchedulePhotoScopeDishLookup;
use App\Modules\SchedulePhoto\Infrastructure\Dictionary\MarkdownSchedulePhotoAliasDictionary;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SchedulePhotoRematcherTest extends TestCase
{
    private const string RUN_ID = '11111111-1111-4111-8111-111111111111';

    #[Test]
    public function writes_match_and_discarded_in_one_cas_from_ocr_running(): void
    {
        $run = $this->makeRun(SchedulePhotoRunStatus::OcrRunning, [
            new SchedulePhotoObservationRecord('Ветчинный', ['2026-08-14', '2026-08-13']),
            new SchedulePhotoObservationRecord('непонятное', ['2026-08-15']),
            new SchedulePhotoObservationRecord('Суп', ['2026-08-01'], 'out_of_window'),
            new SchedulePhotoObservationRecord('борщ', ['2026-08-16']),
        ]);

        $runs = $this->createMock(SchedulePhotoRunRepositoryInterface::class);
        $runs->method('findById')->willReturn($run);
        $runs->expects($this->once())->method('update')->with(
            self::RUN_ID,
            $this->callback(function (SchedulePhotoRunPatchDto $dto): bool {
                $this->assertSame(SchedulePhotoRunStatus::Matched, $dto->status);
                $this->assertFalse($dto->hasObservations());
                $this->assertSame(1, $dto->matchResult?->matchedCount);
                $this->assertSame('Салат с ветчиной', $dto->matchResult?->matched[0]->dishName);
                $this->assertSame(7, $dto->matchResult?->matched[0]->dishId);
                $this->assertSame(['2026-08-13', '2026-08-14'], $dto->matchResult?->matched[0]->dates);
                $this->assertSame('Ветчинный', $dto->matchResult?->matched[0]->rawTitle);

                $issueTitles = array_map(
                    static fn ($issue): string => $issue->rawTitle,
                    $dto->matchResult?->issues ?? [],
                );
                $this->assertSame(['непонятное', 'борщ'], $issueTitles);
                $this->assertSame(
                    SchedulePhotoMatchIssueCode::DishNotFound,
                    $dto->matchResult?->issues[0]->code,
                );
                $this->assertSame(
                    SchedulePhotoMatchIssueCode::DishAmbiguous,
                    $dto->matchResult?->issues[1]->code,
                );

                $discarded = [];
                foreach ($dto->discarded ?? [] as $row) {
                    $discarded[$row->rawTitle] = $row->reason;
                }
                $this->assertSame([
                    'непонятное' => 'dish_not_found',
                    'Суп' => 'out_of_window',
                    'борщ' => 'dish_ambiguous',
                ], $discarded);
                $this->assertNull($dto->errorMessage);

                return true;
            }),
            [SchedulePhotoRunStatus::OcrRunning],
        )->willReturn($run);

        $catalog = $this->createMock(SchedulePhotoCatalogScopeBuilderInterface::class);
        $catalog->expects($this->once())->method('build')->with(
            'http://localhost:8083',
            1,
            [2],
        )->willReturn($this->scope());

        $rematcher = new SchedulePhotoRematcher(
            runs: $runs,
            access: new SchedulePhotoRunAccess($runs),
            catalogScope: $catalog,
            retriever: $this->retriever(),
        );

        $rematcher->rematch(self::RUN_ID);
    }

    #[Test]
    public function rewrites_snapshot_from_matched(): void
    {
        $run = $this->makeRun(SchedulePhotoRunStatus::Matched, [
            new SchedulePhotoObservationRecord('Ветчинный', ['2026-08-13']),
        ]);

        $runs = $this->createMock(SchedulePhotoRunRepositoryInterface::class);
        $runs->method('findById')->willReturn($run);
        $runs->expects($this->once())->method('update')->with(
            self::RUN_ID,
            $this->anything(),
            [SchedulePhotoRunStatus::Matched],
        )->willReturn($run);

        $catalog = $this->createStub(SchedulePhotoCatalogScopeBuilderInterface::class);
        $catalog->method('build')->willReturn($this->scope());

        $rematcher = new SchedulePhotoRematcher(
            runs: $runs,
            access: new SchedulePhotoRunAccess($runs),
            catalogScope: $catalog,
            retriever: $this->retriever(),
        );

        $rematcher->rematch(self::RUN_ID);
    }

    #[Test]
    public function rejects_run_without_observations(): void
    {
        $run = $this->makeRun(SchedulePhotoRunStatus::Matched, null);

        $runs = $this->createMock(SchedulePhotoRunRepositoryInterface::class);
        $runs->method('findById')->willReturn($run);
        $runs->expects($this->never())->method('update');

        $catalog = $this->createMock(SchedulePhotoCatalogScopeBuilderInterface::class);
        $catalog->expects($this->never())->method('build');

        $rematcher = new SchedulePhotoRematcher(
            runs: $runs,
            access: new SchedulePhotoRunAccess($runs),
            catalogScope: $catalog,
            retriever: $this->retriever(),
        );

        try {
            $rematcher->rematch(self::RUN_ID);
            $this->fail('Expected SchedulePhotoDomainException');
        } catch (SchedulePhotoDomainException $exception) {
            $this->assertSame(409, $exception->statusCode());
        }
    }

    #[Test]
    public function rematch_owned_rejects_foreign_actor_and_non_matched_status(): void
    {
        foreach ([SchedulePhotoRunStatus::OcrRunning, SchedulePhotoRunStatus::Applying] as $status) {
            $runs = $this->createMock(SchedulePhotoRunRepositoryInterface::class);
            $runs->method('findById')->willReturn($this->makeRun($status, [
                new SchedulePhotoObservationRecord('Ветчинный', ['2026-08-13']),
            ]));
            $runs->expects($this->never())->method('update');

            $catalog = $this->createMock(SchedulePhotoCatalogScopeBuilderInterface::class);
            $catalog->expects($this->never())->method('build');

            $rematcher = new SchedulePhotoRematcher(
                runs: $runs,
                access: new SchedulePhotoRunAccess($runs),
                catalogScope: $catalog,
                retriever: $this->retriever(),
            );

            try {
                $rematcher->rematchOwned(self::RUN_ID, 42);
                $this->fail('Expected SchedulePhotoDomainException');
            } catch (SchedulePhotoDomainException $exception) {
                $this->assertSame(409, $exception->statusCode());
            }
        }

        $runs = $this->createMock(SchedulePhotoRunRepositoryInterface::class);
        $runs->method('findById')->willReturn($this->makeRun(SchedulePhotoRunStatus::Matched, [
            new SchedulePhotoObservationRecord('Ветчинный', ['2026-08-13']),
        ]));
        $runs->expects($this->never())->method('update');

        $rematcher = new SchedulePhotoRematcher(
            runs: $runs,
            access: new SchedulePhotoRunAccess($runs),
            catalogScope: $this->createStub(SchedulePhotoCatalogScopeBuilderInterface::class),
            retriever: $this->retriever(),
        );

        try {
            $rematcher->rematchOwned(self::RUN_ID, 7);
            $this->fail('Expected SchedulePhotoDomainException');
        } catch (SchedulePhotoDomainException $exception) {
            $this->assertSame(404, $exception->statusCode());
        }
    }

    #[Test]
    public function does_not_write_from_applying_or_applied(): void
    {
        foreach ([SchedulePhotoRunStatus::Applying, SchedulePhotoRunStatus::Applied] as $status) {
            $runs = $this->createMock(SchedulePhotoRunRepositoryInterface::class);
            $runs->method('findById')->willReturn($this->makeRun($status, [
                new SchedulePhotoObservationRecord('Ветчинный', ['2026-08-13']),
            ]));
            $runs->expects($this->never())->method('update');

            $catalog = $this->createMock(SchedulePhotoCatalogScopeBuilderInterface::class);
            $catalog->expects($this->never())->method('build');

            $rematcher = new SchedulePhotoRematcher(
                runs: $runs,
                access: new SchedulePhotoRunAccess($runs),
                catalogScope: $catalog,
                retriever: $this->retriever(),
            );

            try {
                $rematcher->rematch(self::RUN_ID);
                $this->fail('Expected SchedulePhotoDomainException');
            } catch (SchedulePhotoDomainException $exception) {
                $this->assertSame(409, $exception->statusCode());
            }
        }
    }

    /**
     * @param  list<SchedulePhotoObservationRecord>|null  $observations
     */
    private function makeRun(SchedulePhotoRunStatus $status, ?array $observations): SchedulePhotoRunRecord
    {
        return new SchedulePhotoRunRecord(
            id: self::RUN_ID,
            status: $status,
            baseUrl: 'http://localhost:8083',
            dateFrom: '2026-08-13',
            dateTo: '2026-08-19',
            restaurantId: 1,
            categoryIds: [2],
            createdByMaxUserId: 42,
            photoPath: '/tmp/photo.jpg',
            observations: $observations,
        );
    }

    /**
     * @return list<SchedulePhotoCatalogScopeDishDto>
     */
    private function scope(): array
    {
        return [
            new SchedulePhotoCatalogScopeDishDto(7, 'Салат с ветчиной', 2, 'Салаты'),
            new SchedulePhotoCatalogScopeDishDto(1, 'Борщ', 4, 'Супы'),
            new SchedulePhotoCatalogScopeDishDto(2, 'Борщ', 9, 'Обед'),
        ];
    }

    private function retriever(): SchedulePhotoLineRetriever
    {
        $reader = $this->createStub(SchedulePhotoAliasesReaderInterface::class);
        $reader->method('readMarkdown')->willReturn(<<<'MD'
| OCR | Канон |
|-----|-------|
| Ветчинный | Салат с ветчиной |
| борщ | Борщ |
MD);
        $dictionary = new MarkdownSchedulePhotoAliasDictionary($reader);

        return new SchedulePhotoLineRetriever(
            $dictionary,
            new SchedulePhotoScopeDishLookup($dictionary),
            new SchedulePhotoObservationAggregator($dictionary),
        );
    }
}
