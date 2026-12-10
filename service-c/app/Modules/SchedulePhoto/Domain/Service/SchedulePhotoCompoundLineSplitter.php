<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Domain\Service;

use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoCatalogScopeDishDto;
use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoAliasDictionaryInterface;
use App\Modules\SchedulePhoto\Domain\Enum\SchedulePhotoLineDecision;

/**
 * Режет сырую OCR-строку на блюда текущего catalog scope.
 *
 * Сначала вся строка должна быть не найдена как одно блюдо: это делает retrieval.
 * Здесь «;» и «,» — список, пробел — покрытие именами каталога.
 * Если в списке по знакам препинания хотя бы один кусок — одно блюдо, каждый кусок
 * становится своей строкой. Алиас на всю сырую строку не пишется.
 * Покрытие по пробелам принимается только целиком и однозначно.
 */
final class SchedulePhotoCompoundLineSplitter
{
    private const int MAX_COVERS = 8;

    private readonly SchedulePhotoScopeLexicon $lexicon;

    public function __construct(
        private readonly SchedulePhotoAliasDictionaryInterface $aliasDictionary,
        private readonly SchedulePhotoScopeDishLookup $scopeDishLookup,
        private readonly SchedulePhotoSignificantTokens $tokens,
    ) {
        $this->lexicon = new SchedulePhotoScopeLexicon($aliasDictionary, $tokens);
    }

    /**
     * @param  list<SchedulePhotoCatalogScopeDishDto>  $scope
     */
    public function split(string $rawTitle, array $scope): SchedulePhotoCompoundSplit
    {
        $punctuation = $this->punctuationSplit($rawTitle, $scope);
        if ($punctuation !== null && ($punctuation->isComplete() || $punctuation->hasSeparateLines())) {
            return $punctuation;
        }

        $covers = $this->wordCovers($rawTitle, $scope);
        if ($covers === null) {
            return $punctuation ?? new SchedulePhotoCompoundSplit(
                note: 'Строка покрывается несколькими наборами блюд, автоматически не режем. Алиас на всю строку не записывается.',
            );
        }

        if (count($covers) === 1) {
            return new SchedulePhotoCompoundSplit(parts: $covers[0]);
        }

        if (count($covers) > 1) {
            return new SchedulePhotoCompoundSplit(note: $this->ambiguousCoversNote($covers));
        }

        return $punctuation ?? new SchedulePhotoCompoundSplit;
    }

    /**
     * Список по «;» и «,». null — разделителя нет или ни один кусок не узнал каталог.
     *
     * Хотя бы одно однозначное блюдо разводит куски по отдельным строкам.
     * note и aliasFragment остаются, чтобы целую сырую строку не записать одним алиасом.
     *
     * @param  list<SchedulePhotoCatalogScopeDishDto>  $scope
     */
    private function punctuationSplit(string $rawTitle, array $scope): ?SchedulePhotoCompoundSplit
    {
        if (preg_match('/[;,]/u', $rawTitle) !== 1) {
            return null;
        }

        $chunks = preg_split('/\s*[;,]\s*/u', $rawTitle) ?: [];
        $chunks = array_values(array_filter(
            array_map(trim(...), $chunks),
            static fn (string $chunk): bool => $chunk !== '',
        ));
        if (count($chunks) < 2) {
            return null;
        }

        $recognized = 0;
        $parts = [];
        $segments = [];
        $foundNames = [];
        $ambiguousTitles = [];
        $missingTitles = [];

        foreach ($chunks as $chunk) {
            $classified = $this->classifyPhrase($chunk, $scope);
            if ($classified['kind'] === 'dish' && $classified['dish'] !== null) {
                $recognized++;
                $parts[] = new SchedulePhotoCompoundSplitPart($classified['title'], $classified['dish']);
                $segments[] = new SchedulePhotoCompoundSegment(
                    $classified['title'],
                    SchedulePhotoLineDecision::Matched,
                    dish: $classified['dish'],
                );
                $foundNames[] = '«'.$classified['dish']->name.'»';

                continue;
            }

            if ($classified['kind'] === 'ambiguous') {
                $recognized++;
                $ambiguousTitles[] = $classified['title'];
                $segments[] = new SchedulePhotoCompoundSegment(
                    $classified['title'],
                    SchedulePhotoLineDecision::Ambiguous,
                    candidates: $classified['candidates'],
                );

                continue;
            }

            $missingTitles[] = $classified['title'];
            $segments[] = new SchedulePhotoCompoundSegment(
                $classified['title'],
                SchedulePhotoLineDecision::NotFound,
                aliasFragment: $classified['title'],
            );
        }

        if ($recognized === 0) {
            return null;
        }

        if ($ambiguousTitles === [] && $missingTitles === [] && count($parts) >= 2) {
            return new SchedulePhotoCompoundSplit(parts: $parts);
        }

        $needsHuman = [...$ambiguousTitles, ...$missingTitles];
        $aliasFragment = count($needsHuman) === 1 ? $needsHuman[0] : null;
        $note = $this->punctuationNote($foundNames, $ambiguousTitles, $missingTitles, $aliasFragment);

        if ($parts !== []) {
            return new SchedulePhotoCompoundSplit(
                note: $note,
                aliasFragment: $aliasFragment,
                segments: $segments,
            );
        }

        return new SchedulePhotoCompoundSplit(
            note: $note,
            aliasFragment: $aliasFragment,
        );
    }

    /**
     * @param  list<string>  $foundNames
     * @param  list<string>  $ambiguousTitles
     * @param  list<string>  $missingTitles
     */
    private function punctuationNote(
        array $foundNames,
        array $ambiguousTitles,
        array $missingTitles,
        ?string $aliasFragment,
    ): string {
        $sentences = ['В строке несколько блюд.'];
        if ($foundNames !== []) {
            $sentences[] = 'В каталоге: '.implode(', ', $foundNames).'.';
        }
        if ($ambiguousTitles !== []) {
            $quoted = array_map(static fn (string $title): string => '«'.$title.'»', $ambiguousTitles);
            $sentences[] = implode(', ', $quoted).' — несколько кандидатов.';
        }
        if ($missingTitles !== []) {
            $quoted = array_map(static fn (string $title): string => '«'.$title.'»', $missingTitles);
            $sentences[] = 'Без канона: '.implode(', ', $quoted).'.';
        }
        if ($aliasFragment !== null) {
            $sentences[] = 'Алиас запишется только для «'.$aliasFragment.'», не для всей строки.';
        } else {
            $sentences[] = 'Алиас на всю строку не записывается.';
        }

        return implode(' ', $sentences);
    }

    /**
     * Покрытия строки именами каталога. null — покрытий два и больше не набралось,
     * либо их слишком много, чтобы выбрать одно.
     *
     * @param  list<SchedulePhotoCatalogScopeDishDto>  $scope
     * @return list<list<SchedulePhotoCompoundSplitPart>>|null
     */
    private function wordCovers(string $rawTitle, array $scope): ?array
    {
        $tokens = $this->tokens->ordered($rawTitle);
        $count = count($tokens);
        if ($count < 2) {
            return [];
        }

        /** @var array<int, list<list<SchedulePhotoCompoundSplitPart>>> $ways */
        $ways = array_fill(0, $count + 1, []);
        $ways[$count] = [[]];
        $overflow = false;

        for ($start = $count - 1; $start >= 0; $start--) {
            for ($end = $start + 1; $end <= $count; $end++) {
                $phrase = implode(' ', array_slice($tokens, $start, $end - $start));
                $dish = $this->uniqueDish($phrase, $scope);
                if ($dish === null) {
                    continue;
                }

                foreach ($ways[$end] as $tail) {
                    $ways[$start][] = array_merge(
                        [new SchedulePhotoCompoundSplitPart($phrase, $dish)],
                        $tail,
                    );
                    if (count($ways[$start]) > self::MAX_COVERS) {
                        $overflow = true;
                        break 2;
                    }
                }
            }
        }

        if ($overflow) {
            return null;
        }

        $covers = [];
        $seen = [];
        foreach ($ways[0] as $cover) {
            if (count($cover) < 2) {
                continue;
            }
            $key = implode("\0", array_map(
                static fn (SchedulePhotoCompoundSplitPart $part): string => (string) $part->dish->id,
                $cover,
            ));
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $covers[] = $cover;
        }

        return $covers;
    }

    /**
     * @param  list<list<SchedulePhotoCompoundSplitPart>>  $covers
     */
    private function ambiguousCoversNote(array $covers): string
    {
        $rendered = [];
        foreach (array_slice($covers, 0, 4) as $cover) {
            $names = array_map(
                static fn (SchedulePhotoCompoundSplitPart $part): string => '«'.$part->dish->name.'»',
                $cover,
            );
            $rendered[] = implode(' + ', $names);
        }

        return 'Строка покрывается несколькими наборами блюд, автоматически не режем: '
            .implode('; ', $rendered)
            .'. Алиас на всю строку не записывается.';
    }

    /**
     * Одно блюдо scope по точному ключу или тем же словам. Алиас — только если в каталоге пусто.
     *
     * @param  list<SchedulePhotoCatalogScopeDishDto>  $scope
     */
    private function uniqueDish(string $phrase, array $scope): ?SchedulePhotoCatalogScopeDishDto
    {
        $classified = $this->classifyPhrase($phrase, $scope);

        return $classified['kind'] === 'dish' ? $classified['dish'] : null;
    }

    /**
     * @param  list<SchedulePhotoCatalogScopeDishDto>  $scope
     * @return array{kind: 'dish'|'ambiguous'|'none', title: string, dish: ?SchedulePhotoCatalogScopeDishDto, candidates: list<SchedulePhotoCatalogScopeDishDto>}
     */
    private function classifyPhrase(string $phrase, array $scope): array
    {
        $trimmed = trim($phrase);
        $stripped = $this->stripTrailingSentencePunctuation($trimmed);
        if ($stripped !== $trimmed) {
            $retry = $this->classify($stripped, $scope);
            if ($retry['kind'] !== 'none') {
                return ['title' => $stripped, ...$retry];
            }
        }

        $direct = $this->classify($trimmed, $scope);
        if ($direct['kind'] !== 'none') {
            return ['title' => $trimmed, ...$direct];
        }

        return ['kind' => 'none', 'title' => $stripped, 'dish' => null, 'candidates' => []];
    }

    /**
     * @param  list<SchedulePhotoCatalogScopeDishDto>  $scope
     * @return array{kind: 'dish'|'ambiguous'|'none', dish: ?SchedulePhotoCatalogScopeDishDto, candidates: list<SchedulePhotoCatalogScopeDishDto>}
     */
    private function classify(string $phrase, array $scope): array
    {
        if (trim($phrase) === '') {
            return ['kind' => 'none', 'dish' => null, 'candidates' => []];
        }

        $found = $this->lexicon->catalogCandidates($scope, $phrase);

        if (count($found) === 1) {
            return ['kind' => 'dish', 'dish' => $found[0], 'candidates' => []];
        }
        if (count($found) > 1) {
            return ['kind' => 'ambiguous', 'dish' => null, 'candidates' => $found];
        }

        $canon = $this->aliasDictionary->resolveCanon($phrase);
        if ($canon === null || trim($canon) === '') {
            return ['kind' => 'none', 'dish' => null, 'candidates' => []];
        }

        $aliased = $this->uniqueById($this->scopeDishLookup->findScopeDishes($scope, $canon));
        if (count($aliased) === 1) {
            return ['kind' => 'dish', 'dish' => $aliased[0], 'candidates' => []];
        }
        if (count($aliased) > 1) {
            return ['kind' => 'ambiguous', 'dish' => null, 'candidates' => $aliased];
        }

        return ['kind' => 'none', 'dish' => null, 'candidates' => []];
    }

    private function stripTrailingSentencePunctuation(string $value): string
    {
        $stripped = preg_replace('/[.。!?…]+$/u', '', $value) ?? $value;

        return trim($stripped);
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
