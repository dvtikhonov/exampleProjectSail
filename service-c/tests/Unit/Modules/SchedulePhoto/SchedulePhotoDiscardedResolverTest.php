<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\SchedulePhoto;

use App\Modules\SchedulePhoto\Application\Contract\SchedulePhotoCatalogScopeBuilderInterface;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoCatalogScopeDishDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoDiscardedRowDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoResolveDiscardedDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoRunCreateDto;
use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoRunPatchDto;
use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoAliasDictionaryInterface;
use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoAliasesWriterInterface;
use App\Modules\SchedulePhoto\Application\UseCase\Discarded\SchedulePhotoDiscardedResolver;
use App\Modules\SchedulePhoto\Application\UseCase\Rematch\SchedulePhotoRematcher;
use App\Modules\SchedulePhoto\Application\UseCase\Start\SchedulePhotoRunAccess;
use App\Modules\SchedulePhoto\Domain\Enum\SchedulePhotoRunStatus;
use App\Modules\SchedulePhoto\Domain\Exception\SchedulePhotoDomainException;
use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoObservationRecord;
use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoRunRecord;
use App\Modules\SchedulePhoto\Domain\Repository\SchedulePhotoRunRepositoryInterface;
use App\Modules\SchedulePhoto\Domain\Service\SchedulePhotoLineRetriever;
use App\Modules\SchedulePhoto\Domain\Service\SchedulePhotoObservationAggregator;
use App\Modules\SchedulePhoto\Domain\Service\SchedulePhotoScopeDishLookup;
use App\Modules\SchedulePhoto\Domain\Service\SchedulePhotoStoredMatchEntries;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SchedulePhotoDiscardedResolverTest extends TestCase
{
    private const string RUN_ID = '22222222-2222-4222-8222-222222222222';

    #[Test]
    public function alias_then_rematch_closes_the_same_raw_title_on_every_day(): void
    {
        $dictionary = new MutableSchedulePhotoAliasDictionary;
        $store = new SchedulePhotoRunStore($this->matchedRun(
            observations: [
                new SchedulePhotoObservationRecord('пюрэшка', ['2026-08-13']),
                new SchedulePhotoObservationRecord('Пюрэшка', ['2026-08-14']),
            ],
            discarded: [
                new SchedulePhotoDiscardedRowDto('пюрэшка', 'dish_not_found', ['2026-08-13']),
                new SchedulePhotoDiscardedRowDto('Пюрэшка', 'dish_not_found', ['2026-08-14']),
            ],
        ));
        $writer = $this->createMock(SchedulePhotoAliasesWriterInterface::class);
        $writer->expects($this->once())
            ->method('upsertPair')
            ->with('пюрэшка', 'Пюре')
            ->willReturnCallback(function (string $ocr, string $canon) use ($dictionary): bool {
                $dictionary->put($ocr, $canon);

                return true;
            });

        $updated = $this->resolver($store, $dictionary, $writer)->resolveDiscarded(
            new SchedulePhotoResolveDiscardedDto(
                runId: self::RUN_ID,
                rawTitle: 'пюрэшка',
                dates: ['2026-08-13'],
                dishName: 'Пюре',
            ),
            42,
        );

        $this->assertSame(1, $updated->run->matchResult?->matchedCount);
        $this->assertSame(['2026-08-13', '2026-08-14'], $updated->run->matchResult?->matched[0]->dates);
        $this->assertSame([], $updated->run->discarded);
        $this->assertSame('Пюре', $dictionary->resolveCanon('Пюрэшка'));
    }

    #[Test]
    public function failed_alias_write_does_not_rematch(): void
    {
        $dictionary = new MutableSchedulePhotoAliasDictionary;
        $store = new SchedulePhotoRunStore($this->matchedRun(
            observations: [
                new SchedulePhotoObservationRecord('пюрэшка', []),
            ],
            discarded: [
                new SchedulePhotoDiscardedRowDto('пюрэшка', 'dish_not_found'),
            ],
        ));
        $writer = $this->createMock(SchedulePhotoAliasesWriterInterface::class);
        $writer->expects($this->once())
            ->method('upsertPair')
            ->willThrowException(new RuntimeException('disk full'));

        try {
            $this->resolver($store, $dictionary, $writer)->resolveDiscarded(
                new SchedulePhotoResolveDiscardedDto(
                    runId: self::RUN_ID,
                    rawTitle: 'пюрэшка',
                    dates: ['2026-08-16'],
                    dishName: 'Пюре',
                ),
                42,
            );
            $this->fail('Expected SchedulePhotoDomainException');
        } catch (SchedulePhotoDomainException $exception) {
            $this->assertSame(500, $exception->statusCode());
            $this->assertStringContainsString('disk full', $exception->getMessage());
        }

        $this->assertSame(['2026-08-16'], $store->run->observations[0]->dates ?? null);
        $this->assertNull($store->run->matchResult);
        $this->assertSame('пюрэшка', $store->run->discarded[0]->rawTitle);
        $this->assertNull($dictionary->resolveCanon('пюрэшка'));
    }

    #[Test]
    public function keeps_photo_dates_already_stored_on_the_observation(): void
    {
        $dictionary = new MutableSchedulePhotoAliasDictionary;
        $store = new SchedulePhotoRunStore($this->matchedRun(
            observations: [
                new SchedulePhotoObservationRecord('пюрэшка', ['2026-08-15']),
            ],
            discarded: [
                new SchedulePhotoDiscardedRowDto('пюрэшка', 'dish_not_found', ['2026-08-15']),
            ],
        ));
        $writer = $this->createMock(SchedulePhotoAliasesWriterInterface::class);
        $writer->expects($this->once())
            ->method('upsertPair')
            ->with('пюрэшка', 'Пюре')
            ->willReturnCallback(function (string $ocr, string $canon) use ($dictionary): bool {
                $dictionary->put($ocr, $canon);

                return true;
            });

        $updated = $this->resolver($store, $dictionary, $writer)->resolveDiscarded(
            new SchedulePhotoResolveDiscardedDto(
                runId: self::RUN_ID,
                rawTitle: 'пюрэшка',
                dates: ['2026-08-13', '2026-08-14', '2026-08-15', '2026-08-16', '2026-08-17', '2026-08-18', '2026-08-19'],
                dishName: 'Пюре',
            ),
            42,
        );

        $this->assertSame(['2026-08-15'], $updated->run->observations[0]->dates ?? null);
        $this->assertSame(['2026-08-15'], $updated->run->matchResult?->matched[0]->dates);
    }

    #[Test]
    public function complete_catalog_split_does_not_write_an_alias(): void
    {
        $dictionary = new MutableSchedulePhotoAliasDictionary;
        $store = new SchedulePhotoRunStore($this->matchedRun(
            observations: [
                new SchedulePhotoObservationRecord('пюре булгур', ['2026-08-13']),
            ],
            discarded: [
                new SchedulePhotoDiscardedRowDto('пюре булгур', 'dish_not_found', ['2026-08-13']),
            ],
        ));
        $writer = $this->createMock(SchedulePhotoAliasesWriterInterface::class);
        $writer->expects($this->never())->method('upsertPair');

        $updated = $this->resolver($store, $dictionary, $writer, [
            new SchedulePhotoCatalogScopeDishDto(1, 'Пюре', 2, 'Гарнир'),
            new SchedulePhotoCatalogScopeDishDto(2, 'Булгур', 2, 'Гарнир'),
        ])->resolveDiscarded(
            new SchedulePhotoResolveDiscardedDto(
                runId: self::RUN_ID,
                rawTitle: 'пюре булгур',
                dates: ['2026-08-13'],
                dishName: 'Пюре',
            ),
            42,
        );

        $this->assertSame(2, $updated->run->matchResult?->matchedCount);
        $this->assertSame([], $updated->run->discarded);
        $this->assertNull($dictionary->resolveCanon('пюре булгур'));
    }

    #[Test]
    public function partial_list_aliases_only_the_missing_fragment(): void
    {
        $dictionary = new MutableSchedulePhotoAliasDictionary;
        $store = new SchedulePhotoRunStore($this->matchedRun(
            observations: [
                new SchedulePhotoObservationRecord('макароны, карт. с зеленью.', ['2026-08-13']),
            ],
            discarded: [
                new SchedulePhotoDiscardedRowDto('макароны, карт. с зеленью.', 'dish_not_found', ['2026-08-13']),
            ],
        ));
        $writer = $this->createMock(SchedulePhotoAliasesWriterInterface::class);
        $writer->expects($this->once())
            ->method('upsertPair')
            ->with('карт. с зеленью', 'Картофель с зеленью')
            ->willReturnCallback(function (string $ocr, string $canon) use ($dictionary): bool {
                $dictionary->put($ocr, $canon);

                return true;
            });

        $updated = $this->resolver($store, $dictionary, $writer, [
            new SchedulePhotoCatalogScopeDishDto(8, 'Макароны', 2, 'Гарнир'),
            new SchedulePhotoCatalogScopeDishDto(9, 'Картофель с зеленью', 2, 'Гарнир'),
        ])->resolveDiscarded(
            new SchedulePhotoResolveDiscardedDto(
                runId: self::RUN_ID,
                rawTitle: 'макароны, карт. с зеленью.',
                dates: ['2026-08-13'],
                dishName: 'Картофель с зеленью',
            ),
            42,
        );

        $names = array_map(
            static fn ($row): string => $row->dishName,
            $updated->run->matchResult?->matched ?? [],
        );
        sort($names);
        $this->assertSame(['Картофель с зеленью', 'Макароны'], $names);
        $this->assertSame([], $updated->run->discarded);
        $this->assertNull($dictionary->resolveCanon('макароны, карт. с зеленью.'));
    }

    #[Test]
    public function several_missing_fragments_do_not_alias_the_whole_line(): void
    {
        $dictionary = new MutableSchedulePhotoAliasDictionary;
        $store = new SchedulePhotoRunStore($this->matchedRun(
            observations: [
                new SchedulePhotoObservationRecord('суп, хз, фигня', ['2026-08-13']),
            ],
            discarded: [
                new SchedulePhotoDiscardedRowDto('суп, хз, фигня', 'dish_not_found', ['2026-08-13']),
            ],
        ));
        $writer = $this->createMock(SchedulePhotoAliasesWriterInterface::class);
        $writer->expects($this->never())->method('upsertPair');

        try {
            $this->resolver($store, $dictionary, $writer, [
                new SchedulePhotoCatalogScopeDishDto(4, 'Суп', 3, 'Супы'),
            ])->resolveDiscarded(
                new SchedulePhotoResolveDiscardedDto(
                    runId: self::RUN_ID,
                    rawTitle: 'суп, хз, фигня',
                    dates: ['2026-08-13'],
                    dishName: 'Суп',
                ),
                42,
            );
            $this->fail('Expected SchedulePhotoDomainException');
        } catch (SchedulePhotoDomainException $exception) {
            $this->assertSame(422, $exception->statusCode());
            $this->assertStringContainsString('Алиас на всю строку не записывается', $exception->getMessage());
        }

        $this->assertNull($store->run->matchResult);
        $this->assertSame('суп, хз, фигня', $store->run->discarded[0]->rawTitle);
    }

    /**
     * @param  list<SchedulePhotoObservationRecord>|null  $observations
     * @param  list<SchedulePhotoDiscardedRowDto>  $discarded
     */
    private function matchedRun(?array $observations, array $discarded): SchedulePhotoRunRecord
    {
        return new SchedulePhotoRunRecord(
            id: self::RUN_ID,
            status: SchedulePhotoRunStatus::Matched,
            baseUrl: 'http://localhost:8083',
            dateFrom: '2026-08-13',
            dateTo: '2026-08-19',
            restaurantId: 1,
            categoryIds: [2],
            createdByMaxUserId: 42,
            photoPath: '/tmp/photo.jpg',
            discarded: $discarded,
            observations: $observations,
        );
    }

    /**
     * @param  list<SchedulePhotoCatalogScopeDishDto>|null  $scope
     */
    private function resolver(
        SchedulePhotoRunStore $store,
        MutableSchedulePhotoAliasDictionary $dictionary,
        SchedulePhotoAliasesWriterInterface $writer,
        ?array $scope = null,
    ): SchedulePhotoDiscardedResolver {
        $runs = new SchedulePhotoRunRepositoryDouble($store);
        $catalog = $this->createStub(SchedulePhotoCatalogScopeBuilderInterface::class);
        $catalog->method('build')->willReturn($scope ?? [
            new SchedulePhotoCatalogScopeDishDto(10, 'Пюре', 2, 'Гарнир'),
        ]);
        $lookup = new SchedulePhotoScopeDishLookup($dictionary);

        return new SchedulePhotoDiscardedResolver(
            access: new SchedulePhotoRunAccess($runs),
            aliasDictionary: $dictionary,
            aliasesWriter: $writer,
            catalogScope: $catalog,
            rematcher: new SchedulePhotoRematcher(
                runs: $runs,
                access: new SchedulePhotoRunAccess($runs),
                catalogScope: $catalog,
                retriever: new SchedulePhotoLineRetriever(
                    $dictionary,
                    $lookup,
                    new SchedulePhotoObservationAggregator($dictionary),
                ),
            ),
            storedMatchEntries: new SchedulePhotoStoredMatchEntries,
            scopeDishLookup: $lookup,
        );
    }
}

/**
 * In-memory словарь для проверки, что rematch видит алиас только после upsert.
 */
final class MutableSchedulePhotoAliasDictionary implements SchedulePhotoAliasDictionaryInterface
{
    /** @var array<string, string> */
    private array $pairs = [];

    public function resolveCanon(string $rawTitle): ?string
    {
        $key = $this->normalizeKey($rawTitle);

        return $key === '' ? null : ($this->pairs[$key] ?? null);
    }

    public function normalizeKey(string $value): string
    {
        return mb_strtolower(trim($value), 'UTF-8');
    }

    public function put(string $rawTitle, string $canon): void
    {
        $key = $this->normalizeKey($rawTitle);
        if ($key !== '') {
            $this->pairs[$key] = $canon;
        }
    }
}

/**
 * Хранит текущий прогон, чтобы CAS-патч был виден следующему чтению.
 */
final class SchedulePhotoRunStore
{
    public function __construct(
        public SchedulePhotoRunRecord $run,
    ) {}
}

/**
 * Репозиторий на один прогон: update применяет patch и возвращает новую запись.
 */
final class SchedulePhotoRunRepositoryDouble implements SchedulePhotoRunRepositoryInterface
{
    public function __construct(
        private readonly SchedulePhotoRunStore $store,
    ) {}

    public function create(SchedulePhotoRunCreateDto $dto): SchedulePhotoRunRecord
    {
        throw new RuntimeException('create не используется в тесте резолвера.');
    }

    public function findById(string $runId): ?SchedulePhotoRunRecord
    {
        if ($this->store->run->id !== $runId) {
            return null;
        }

        return $this->store->run;
    }

    public function update(
        string $runId,
        SchedulePhotoRunPatchDto $dto,
        array $expectedStatuses,
    ): ?SchedulePhotoRunRecord {
        $current = $this->findById($runId);
        if ($current === null || ! in_array($current->status, $expectedStatuses, true)) {
            return null;
        }

        $this->store->run = new SchedulePhotoRunRecord(
            id: $current->id,
            status: $dto->hasStatus() && $dto->status !== null ? $dto->status : $current->status,
            baseUrl: $current->baseUrl,
            dateFrom: $current->dateFrom,
            dateTo: $current->dateTo,
            restaurantId: $current->restaurantId,
            categoryIds: $current->categoryIds,
            createdByMaxUserId: $current->createdByMaxUserId,
            photoPath: $dto->hasPhotoPath() ? $dto->photoPath : $current->photoPath,
            matchResult: $dto->hasMatchResult() ? $dto->matchResult : $current->matchResult,
            discarded: $dto->hasDiscarded() ? ($dto->discarded ?? []) : $current->discarded,
            observations: $dto->hasObservations() ? $dto->observations : $current->observations,
            errorMessage: $dto->hasErrorMessage() ? $dto->errorMessage : $current->errorMessage,
        );

        return $this->store->run;
    }
}
