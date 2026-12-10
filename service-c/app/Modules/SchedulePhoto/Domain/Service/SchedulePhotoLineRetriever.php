<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Domain\Service;

use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoCatalogScopeDishDto;
use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoAliasDictionaryInterface;
use App\Modules\SchedulePhoto\Domain\Enum\SchedulePhotoLineDecision;
use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoObservationRecord;
use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoRetrievedLineRecord;

/**
 * Сопоставляет агрегированные сырые строки OCR с блюдами catalog scope.
 *
 * Алиас обязателен, если он есть: канон проверяется в scope, без отката к сырому имени.
 * Без алиаса — один кандидат по тому же ключу, по перестановке тех же значимых слов
 * или по целым словам более длинного имени, если такое блюдо в scope ровно одно.
 * Scope — только выбранные категории прогона.
 * Если строка не найдена как одно блюдо, она режется по каталогу.
 * Полное однозначное покрытие даёт несколько matched-строк.
 * Список по «;» и «,», в котором хотя бы один кусок — одно блюдо, даёт строку на каждый кусок:
 * найденное блюдо — matched, кусок без канона — not_found, несколько кандидатов — ambiguous.
 * Ноль или больше одного кандидата у целой строки остаются неразрешёнными.
 */
final class SchedulePhotoLineRetriever
{
    private readonly SchedulePhotoSignificantTokens $tokens;

    private readonly SchedulePhotoScopeLexicon $lexicon;

    private readonly SchedulePhotoCompoundLineSplitter $splitter;

    public function __construct(
        private readonly SchedulePhotoAliasDictionaryInterface $aliasDictionary,
        private readonly SchedulePhotoScopeDishLookup $scopeDishLookup,
        private readonly SchedulePhotoObservationAggregator $aggregator,
    ) {
        $this->tokens = new SchedulePhotoSignificantTokens($aliasDictionary);
        $this->lexicon = new SchedulePhotoScopeLexicon($aliasDictionary, $this->tokens);
        $this->splitter = new SchedulePhotoCompoundLineSplitter(
            $aliasDictionary,
            $scopeDishLookup,
            $this->tokens,
        );
    }

    /**
     * @param  list<SchedulePhotoObservationRecord>  $observations
     * @param  list<SchedulePhotoCatalogScopeDishDto>  $scope
     * @return list<SchedulePhotoRetrievedLineRecord>
     */
    public function retrieve(array $observations, array $scope): array
    {
        $lines = [];
        foreach ($this->aggregator->aggregate($observations) as $observation) {
            foreach ($this->resolve($observation, $scope) as $line) {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /**
     * @param  list<SchedulePhotoCatalogScopeDishDto>  $scope
     * @return list<SchedulePhotoRetrievedLineRecord>
     */
    private function resolve(
        SchedulePhotoObservationRecord $observation,
        array $scope,
    ): array {
        if ($observation->reason !== null) {
            return [$this->line($observation, SchedulePhotoLineDecision::Skipped, reason: $observation->reason)];
        }

        if ($this->aliasDictionary->normalizeKey($observation->rawTitle) === '') {
            return [$this->line($observation, SchedulePhotoLineDecision::NotFound)];
        }

        $canon = $this->aliasDictionary->resolveCanon($observation->rawTitle);
        if ($canon !== null && trim($canon) !== '') {
            return [$this->decide($observation, $this->scopeDishLookup->findScopeDishes($scope, $canon))];
        }

        $whole = $this->decide($observation, $this->candidatesWithoutAlias($observation->rawTitle, $scope));
        if ($whole->decision !== SchedulePhotoLineDecision::NotFound) {
            return [$whole];
        }

        $split = $this->splitter->split($observation->rawTitle, $scope);
        if ($split->hasSeparateLines() && $split->segments !== null) {
            $lines = [];
            foreach ($split->segments as $segment) {
                $lines[] = $this->line(
                    new SchedulePhotoObservationRecord($segment->title, $observation->dates),
                    $segment->decision,
                    dish: $segment->dish,
                    candidates: $segment->candidates,
                    aliasFragment: $segment->aliasFragment,
                );
            }

            return $lines;
        }

        if ($split->isComplete() && $split->parts !== null) {
            $lines = [];
            foreach ($split->parts as $part) {
                $lines[] = $this->line(
                    new SchedulePhotoObservationRecord($part->title, $observation->dates),
                    SchedulePhotoLineDecision::Matched,
                    dish: $part->dish,
                );
            }

            return $lines;
        }

        if ($split->note !== null) {
            return [$this->line(
                $observation,
                SchedulePhotoLineDecision::NotFound,
                reason: $split->note,
                aliasFragment: $split->aliasFragment,
            )];
        }

        return [$whole];
    }

    /**
     * Точный ключ — через lookup. Перестановка значимых слов дополняет его,
     * если алиаса нет.
     *
     * @param  list<SchedulePhotoCatalogScopeDishDto>  $scope
     * @return list<SchedulePhotoCatalogScopeDishDto>
     */
    private function candidatesWithoutAlias(string $rawTitle, array $scope): array
    {
        return $this->lexicon->catalogCandidates($scope, $rawTitle);
    }

    /**
     * @param  list<SchedulePhotoCatalogScopeDishDto>  $dishes
     */
    private function decide(
        SchedulePhotoObservationRecord $observation,
        array $dishes,
    ): SchedulePhotoRetrievedLineRecord {
        $unique = $this->uniqueById($dishes);
        $count = count($unique);
        if ($count === 1) {
            return $this->line($observation, SchedulePhotoLineDecision::Matched, dish: $unique[0]);
        }
        if ($count > 1) {
            return $this->line($observation, SchedulePhotoLineDecision::Ambiguous, candidates: $unique);
        }

        return $this->line($observation, SchedulePhotoLineDecision::NotFound);
    }

    /**
     * @param  list<SchedulePhotoCatalogScopeDishDto>  $candidates
     */
    private function line(
        SchedulePhotoObservationRecord $observation,
        SchedulePhotoLineDecision $decision,
        ?SchedulePhotoCatalogScopeDishDto $dish = null,
        array $candidates = [],
        ?string $reason = null,
        ?string $aliasFragment = null,
    ): SchedulePhotoRetrievedLineRecord {
        return new SchedulePhotoRetrievedLineRecord(
            rawTitle: $observation->rawTitle,
            dates: $observation->dates,
            decision: $decision,
            dish: $dish,
            candidates: $candidates,
            reason: $reason,
            aliasFragment: $aliasFragment,
        );
    }

    /**
     * @param  list<SchedulePhotoCatalogScopeDishDto>  $dishes
     * @return list<SchedulePhotoCatalogScopeDishDto>
     */
    private function uniqueById(array $dishes): array
    {
        $unique = [];
        $seen = [];
        foreach ($dishes as $dish) {
            if (isset($seen[$dish->id])) {
                continue;
            }
            $seen[$dish->id] = true;
            $unique[] = $dish;
        }

        return $unique;
    }
}
