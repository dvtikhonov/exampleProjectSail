<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Domain\Service;

use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoCatalogScopeDishDto;
use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoAliasDictionaryInterface;

/**
 * Лексикон catalog scope: имя и набор слов готовятся один раз на сравнение.
 *
 * Сначала полное имя. Состав в скобках («Овощи на пару (брокколи, цветная капуста)»)
 * участвует только если по полному имени кандидатов нет.
 * Точное короткое имя при этом не смешивается с длинным вариантом.
 * Обрезанное окончание («тушен» → «тушеная») — только если кандидатов всё ещё нет
 * и такое блюдо ровно одно. Хвост не длиннее 3 букв: «карт» не становится «картофель».
 * Если и этого нет — слова строки целиком входят в имя без состава в скобках,
 * и такое блюдо в переданном scope ровно одно («Кальмарик» → «Салат "Кальмарик"»).
 * Scope уже ограничен категориями прогона: блюда других категорий сюда не попадают.
 */
final class SchedulePhotoScopeLexicon
{
    public function __construct(
        private readonly SchedulePhotoAliasDictionaryInterface $aliasDictionary,
        private readonly SchedulePhotoSignificantTokens $tokens,
    ) {}

    /**
     * @param  list<SchedulePhotoCatalogScopeDishDto>  $scope
     * @return list<SchedulePhotoCatalogScopeDishDto>
     */
    public function catalogCandidates(array $scope, string $phrase): array
    {
        $full = $this->collect($scope, $phrase, false);
        if ($full !== []) {
            return $full;
        }

        $withoutComposition = $this->collect($scope, $phrase, true);
        if ($withoutComposition !== []) {
            return $withoutComposition;
        }

        $abbreviated = $this->abbreviatedCandidates($scope, $phrase);
        if ($abbreviated !== []) {
            return $abbreviated;
        }

        return $this->containedCandidates($scope, $phrase);
    }

    /**
     * Имя без хвостового состава в скобках и без точки в конце.
     */
    public function withoutComposition(string $name): string
    {
        $without = preg_replace('/\s*\([^)]*\)/u', '', $name) ?? $name;
        $without = preg_replace('/[.。!?…]+$/u', '', $without) ?? $without;
        $collapsed = preg_replace('/\s+/u', ' ', $without) ?? $without;

        return trim($collapsed);
    }

    /**
     * @param  list<SchedulePhotoCatalogScopeDishDto>  $scope
     * @return list<SchedulePhotoCatalogScopeDishDto>
     */
    private function collect(array $scope, string $phrase, bool $compositionOnly): array
    {
        $phraseKey = $this->aliasDictionary->normalizeKey($phrase);
        $needleTokens = $this->tokens->sorted($phrase);
        $found = [];
        $seen = [];

        foreach ($scope as $dish) {
            $name = $compositionOnly ? $this->withoutComposition($dish->name) : $dish->name;
            if ($compositionOnly && $this->sameKey($name, $dish->name)) {
                continue;
            }
            if ($name === '') {
                continue;
            }

            $keyMatch = $phraseKey !== '' && $this->aliasDictionary->normalizeKey($name) === $phraseKey;
            $tokenMatch = $needleTokens !== [] && $this->tokens->sorted($name) === $needleTokens;
            if (! $keyMatch && ! $tokenMatch) {
                continue;
            }
            if (isset($seen[$dish->id])) {
                continue;
            }
            $seen[$dish->id] = true;
            $found[] = $dish;
        }

        return $found;
    }

    private function sameKey(string $left, string $right): bool
    {
        return $this->aliasDictionary->normalizeKey($left) === $this->aliasDictionary->normalizeKey($right);
    }

    /**
     * То же число слов слева направо: слово равно или является обрезанным началом
     * слова блюда (не короче 4 букв, непрочитанный хвост не длиннее 3).
     * Хотя бы одно слово должно быть короче.
     *
     * @param  list<SchedulePhotoCatalogScopeDishDto>  $scope
     * @return list<SchedulePhotoCatalogScopeDishDto>
     */
    private function abbreviatedCandidates(array $scope, string $phrase): array
    {
        $needle = $this->tokens->ordered($phrase);
        if ($needle === []) {
            return [];
        }

        $found = [];
        $seen = [];
        foreach ($scope as $dish) {
            $dishTokens = $this->tokens->ordered($this->withoutComposition($dish->name));
            if (! $this->isAbbreviation($needle, $dishTokens)) {
                continue;
            }
            if (isset($seen[$dish->id])) {
                continue;
            }
            $seen[$dish->id] = true;
            $found[] = $dish;
        }

        return $found;
    }

    /**
     * @param  list<string>  $needle
     * @param  list<string>  $dishTokens
     */
    private function isAbbreviation(array $needle, array $dishTokens): bool
    {
        if ($needle === [] || count($needle) !== count($dishTokens)) {
            return false;
        }

        $shortened = false;
        foreach ($needle as $index => $token) {
            $dishToken = $dishTokens[$index];
            if ($token === $dishToken) {
                continue;
            }
            if ($this->isTruncatedEnding($token, $dishToken)) {
                $shortened = true;

                continue;
            }

            return false;
        }

        return $shortened;
    }

    /**
     * Слова строки — целые слова более длинного имени без состава в скобках.
     * Ищутся только блюда переданного scope, то есть выбранных категорий прогона.
     * Несколько таких блюд возвращаются все: retrieval оставит строку неоднозначной.
     *
     * @param  list<SchedulePhotoCatalogScopeDishDto>  $scope
     * @return list<SchedulePhotoCatalogScopeDishDto>
     */
    private function containedCandidates(array $scope, string $phrase): array
    {
        $needle = $this->tokens->ordered($phrase);
        if ($needle === []) {
            return [];
        }

        $found = [];
        $seen = [];
        foreach ($scope as $dish) {
            $dishTokens = $this->tokens->ordered($this->withoutComposition($dish->name));
            if (! $this->containsWholeWords($needle, $dishTokens)) {
                continue;
            }
            if (isset($seen[$dish->id])) {
                continue;
            }
            $seen[$dish->id] = true;
            $found[] = $dish;
        }

        return $found;
    }

    /**
     * Каждое слово строки есть в имени блюда, и у блюда есть хотя бы одно лишнее слово.
     *
     * @param  list<string>  $needle
     * @param  list<string>  $dishTokens
     */
    private function containsWholeWords(array $needle, array $dishTokens): bool
    {
        if ($needle === [] || count($dishTokens) <= count($needle)) {
            return false;
        }

        $available = array_count_values($dishTokens);
        foreach ($needle as $token) {
            if (($available[$token] ?? 0) < 1) {
                return false;
            }
            $available[$token]--;
        }

        return true;
    }

    /**
     * Слово обрезано на окончание, а не сокращено до произвольного префикса.
     * «тушен» → «тушеная» (хвост «ая»). «карт» → «картофель» — нет.
     */
    private function isTruncatedEnding(string $token, string $dishToken): bool
    {
        $tokenLength = mb_strlen($token, 'UTF-8');
        $endingLength = mb_strlen($dishToken, 'UTF-8') - $tokenLength;

        return $tokenLength >= 4
            && $endingLength >= 1
            && $endingLength <= 3
            && str_starts_with($dishToken, $token);
    }
}
