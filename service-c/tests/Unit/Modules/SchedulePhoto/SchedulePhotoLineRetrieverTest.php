<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\SchedulePhoto;

use App\Modules\SchedulePhoto\Application\Dto\SchedulePhotoCatalogScopeDishDto;
use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoAliasesReaderInterface;
use App\Modules\SchedulePhoto\Domain\Enum\SchedulePhotoLineDecision;
use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoObservationRecord;
use App\Modules\SchedulePhoto\Domain\Record\SchedulePhotoRetrievedLineRecord;
use App\Modules\SchedulePhoto\Domain\Service\SchedulePhotoLineRetriever;
use App\Modules\SchedulePhoto\Domain\Service\SchedulePhotoObservationAggregator;
use App\Modules\SchedulePhoto\Domain\Service\SchedulePhotoScopeDishLookup;
use App\Modules\SchedulePhoto\Infrastructure\Dictionary\MarkdownSchedulePhotoAliasDictionary;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SchedulePhotoLineRetrieverTest extends TestCase
{
    #[Test]
    public function alias_in_scope_matches_catalog_dish(): void
    {
        $retriever = $this->retriever(<<<'MD'
| OCR | Канон |
|-----|-------|
| Ветчинный | салат с ветчиной |
MD);
        $lines = $retriever->retrieve(
            [new SchedulePhotoObservationRecord('Ветчинный', ['2026-08-13'])],
            [
                $this->dish(7, 'Салат с ветчиной', 3, 'Салаты'),
                $this->dish(8, 'Борщ', 4, 'Супы'),
            ],
        );

        $this->assertCount(1, $lines);
        $this->assertSame(SchedulePhotoLineDecision::Matched, $lines[0]->decision);
        $this->assertSame(7, $lines[0]->dish?->id);
        $this->assertSame('Салат с ветчиной', $lines[0]->dish?->name);
        $this->assertSame(3, $lines[0]->dish?->categoryId);
        $this->assertSame(['2026-08-13'], $lines[0]->dates);
        $this->assertSame([], $lines[0]->candidates);
        $this->assertNull($lines[0]->reason);
    }

    #[Test]
    public function alias_outside_scope_stays_unresolved_without_raw_fallback(): void
    {
        $retriever = $this->retriever(<<<'MD'
| OCR | Канон |
|-----|-------|
| Ветчинный | Салат с ветчиной |
MD);
        $lines = $retriever->retrieve(
            [new SchedulePhotoObservationRecord('Ветчинный', ['2026-08-13'])],
            [
                $this->dish(99, 'Ветчинный', 3, 'Салаты'),
                $this->dish(8, 'Борщ', 4, 'Супы'),
            ],
        );

        $this->assertUnresolved($lines[0], SchedulePhotoLineDecision::NotFound);
    }

    #[Test]
    public function alias_matching_two_scope_dishes_is_ambiguous(): void
    {
        $retriever = $this->retriever(<<<'MD'
| OCR | Канон |
|-----|-------|
| Борщ | Борщ |
MD);
        $lines = $retriever->retrieve(
            [new SchedulePhotoObservationRecord('борщ', ['2026-08-13'])],
            [
                $this->dish(1, 'Борщ', 4, 'Супы'),
                $this->dish(2, 'Борщ', 9, 'Обед'),
            ],
        );

        $this->assertAmbiguousIds($lines[0], [1, 2]);
    }

    #[Test]
    public function exact_normalized_name_matches_single_scope_dish(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('Картофельное «пюре»', ['2026-08-14'])],
            [$this->dish(5, 'Картофельное пюре', 2, 'Гарнир')],
        );

        $this->assertSame(SchedulePhotoLineDecision::Matched, $lines[0]->decision);
        $this->assertSame(5, $lines[0]->dish?->id);
        $this->assertSame('Картофельное пюре', $lines[0]->dish?->name);
        $this->assertSame('Картофельное «пюре»', $lines[0]->rawTitle);
    }

    #[Test]
    public function unique_word_permutation_matches_single_scope_dish(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('домашняя котлета', ['2026-08-13'])],
            [
                $this->dish(10, 'Котлета домашняя', 1, 'Горячее'),
                $this->dish(12, 'Котлета домашняя с сыром', 1, 'Горячее'),
                $this->dish(13, 'Сырная котлета', 1, 'Горячее'),
            ],
        );

        $this->assertCount(1, $lines);
        $this->assertSame(SchedulePhotoLineDecision::Matched, $lines[0]->decision);
        $this->assertSame(10, $lines[0]->dish?->id);
        $this->assertSame('Котлета домашняя', $lines[0]->dish?->name);
    }

    #[Test]
    public function weight_and_price_are_not_significant_words(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('Домашняя котлета 100 г 75 ₽', ['2026-08-13'])],
            [$this->dish(10, 'Котлета домашняя', 1, 'Горячее')],
        );

        $this->assertSame(SchedulePhotoLineDecision::Matched, $lines[0]->decision);
        $this->assertSame(10, $lines[0]->dish?->id);
    }

    #[Test]
    public function two_scope_candidates_stay_ambiguous(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('котлета домашняя', ['2026-08-13'])],
            [
                $this->dish(11, 'Домашняя котлета', 2, 'Кафе'),
                $this->dish(10, 'Котлета домашняя', 1, 'Горячее'),
            ],
        );

        $this->assertAmbiguousIds($lines[0], [10, 11]);
    }

    #[Test]
    public function no_candidate_stays_not_found(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('Уха', ['2026-08-13'])],
            [$this->dish(8, 'Борщ', 4, 'Супы')],
        );

        $this->assertUnresolved($lines[0], SchedulePhotoLineDecision::NotFound);
    }

    #[Test]
    public function same_normalized_key_from_different_days_merges_dates(): void
    {
        $lines = $this->retriever('')->retrieve(
            [
                new SchedulePhotoObservationRecord('Котлета домашняя', ['2026-08-15', 'вчера']),
                new SchedulePhotoObservationRecord('котлета  домашняя', ['2026-08-13', '2026-08-15']),
            ],
            [$this->dish(10, 'Котлета домашняя', 1, 'Горячее')],
        );

        $this->assertCount(1, $lines);
        $this->assertSame(SchedulePhotoLineDecision::Matched, $lines[0]->decision);
        $this->assertSame('Котлета домашняя', $lines[0]->rawTitle);
        $this->assertSame(['2026-08-13', '2026-08-15'], $lines[0]->dates);
        $this->assertSame(10, $lines[0]->dish?->id);
    }

    #[Test]
    public function reason_skips_observation_and_keeps_it_out_of_matched_dates(): void
    {
        $lines = $this->retriever('')->retrieve(
            [
                new SchedulePhotoObservationRecord('Борщ', ['2026-08-13']),
                new SchedulePhotoObservationRecord('борщ', ['2026-08-01'], 'out_of_window'),
            ],
            [$this->dish(8, 'Борщ', 4, 'Супы')],
        );

        $this->assertCount(2, $lines);
        $this->assertSame(SchedulePhotoLineDecision::Matched, $lines[0]->decision);
        $this->assertSame(['2026-08-13'], $lines[0]->dates);
        $this->assertSame(8, $lines[0]->dish?->id);
        $this->assertSame(SchedulePhotoLineDecision::Skipped, $lines[1]->decision);
        $this->assertSame('out_of_window', $lines[1]->reason);
        $this->assertSame(['2026-08-01'], $lines[1]->dates);
        $this->assertNull($lines[1]->dish);
    }

    #[Test]
    public function neighboring_catalog_names_split_into_two_dishes(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('пюре булгур', ['2026-08-13', '2026-08-14'])],
            [
                $this->dish(1, 'Пюре', 2, 'Гарнир'),
                $this->dish(2, 'Булгур', 2, 'Гарнир'),
                $this->dish(3, 'Картофельное пюре', 2, 'Гарнир'),
            ],
        );

        $this->assertSame(
            [
                ['пюре', 1, 'Пюре'],
                ['булгур', 2, 'Булгур'],
            ],
            $this->matchedPairs($lines),
        );
        $this->assertSame(['2026-08-13', '2026-08-14'], $lines[0]->dates);
        $this->assertSame(['2026-08-13', '2026-08-14'], $lines[1]->dates);
    }

    #[Test]
    public function abbreviated_second_dish_still_splits_off_an_exact_catalog_name(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('гречка ; капуста тушен', ['2026-08-13'])],
            [
                $this->dish(1, 'Гречка', 2, 'Гарнир'),
                $this->dish(2, 'Гречка с грибами и луком', 2, 'Гарнир'),
                $this->dish(3, 'Гречка с овощами', 2, 'Гарнир'),
                $this->dish(4, 'Капуста тушеная', 2, 'Гарнир'),
                $this->dish(5, 'Картофель с капустой тушеной', 2, 'Гарнир'),
            ],
        );

        $this->assertSame(
            [
                ['гречка', 1, 'Гречка'],
                ['капуста тушен', 4, 'Капуста тушеная'],
            ],
            $this->matchedPairs($lines),
        );
    }

    #[Test]
    public function exact_name_is_not_replaced_by_a_longer_dish(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('гречка', ['2026-08-13'])],
            [
                $this->dish(1, 'Гречка', 2, 'Гарнир'),
                $this->dish(2, 'Гречка с грибами и луком', 2, 'Гарнир'),
                $this->dish(3, 'Гречка с овощами', 2, 'Гарнир'),
            ],
        );

        $this->assertCount(1, $lines);
        $this->assertSame(1, $lines[0]->dish?->id);
    }

    #[Test]
    public function contained_words_match_the_only_dish_in_the_selected_categories(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('Кальмарик', ['2026-08-13'])],
            [
                $this->dish(1, 'Салат "Кальмарик"', 3, 'Салаты'),
                $this->dish(2, 'Борщ', 4, 'Супы'),
            ],
        );

        $this->assertCount(1, $lines);
        $this->assertSame(SchedulePhotoLineDecision::Matched, $lines[0]->decision);
        $this->assertSame(1, $lines[0]->dish?->id);
        $this->assertSame('Салат "Кальмарик"', $lines[0]->dish?->name);
        $this->assertSame(3, $lines[0]->dish?->categoryId);
    }

    #[Test]
    public function contained_words_in_two_selected_categories_stay_ambiguous(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('Кальмарик', ['2026-08-13'])],
            [
                $this->dish(1, 'Салат "Кальмарик"', 3, 'Салаты'),
                $this->dish(2, 'Кальмарик жареный', 8, 'Горячее'),
            ],
        );

        $this->assertCount(1, $lines);
        $this->assertAmbiguousIds($lines[0], [1, 2]);
    }

    #[Test]
    public function parenthetical_ingredients_do_not_count_as_contained_words(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('яйцо', ['2026-08-13'])],
            [
                $this->dish(1, 'Салат "Кальмарик" (кальмар, крабовые палочки, яйцо)', 3, 'Салаты'),
            ],
        );

        $this->assertCount(1, $lines);
        $this->assertUnresolved($lines[0], SchedulePhotoLineDecision::NotFound);
    }

    #[Test]
    public function parenthetical_composition_does_not_block_a_semicolon_split(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('овощи на пару; горошница', ['2026-08-13'])],
            [
                $this->dish(4, 'Овощи на пару (брокколи, цветная капуста)', 2, 'Гарнир'),
                $this->dish(5, 'Горошница', 2, 'Гарнир'),
                $this->dish(6, 'Рис с овощами', 2, 'Гарнир'),
                $this->dish(7, 'Рис с овощами (фасоль стручковая, лук, морковь, горошек)', 2, 'Гарнир'),
            ],
        );

        $this->assertSame(
            [
                ['овощи на пару', 4, 'Овощи на пару (брокколи, цветная капуста)'],
                ['горошница', 5, 'Горошница'],
            ],
            $this->matchedPairs($lines),
        );
    }

    #[Test]
    public function exact_short_name_wins_over_the_same_name_with_composition(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('рис с овощами', ['2026-08-13'])],
            [
                $this->dish(6, 'Рис с овощами', 2, 'Гарнир'),
                $this->dish(7, 'Рис с овощами (фасоль стручковая, лук, морковь, горошек)', 2, 'Гарнир'),
            ],
        );

        $this->assertCount(1, $lines);
        $this->assertSame(6, $lines[0]->dish?->id);
    }

    #[Test]
    public function composition_alone_matches_when_there_is_no_short_name(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('овощи на пару', ['2026-08-13'])],
            [$this->dish(4, 'Овощи на пару (брокколи, цветная капуста)', 2, 'Гарнир')],
        );

        $this->assertCount(1, $lines);
        $this->assertSame(4, $lines[0]->dish?->id);
    }

    #[Test]
    public function two_compositions_of_the_same_short_name_stay_ambiguous(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('баклажаны с помидором', ['2026-08-13'])],
            [
                $this->dish(1, 'Баклажаны с помидором (баклажан печеный, помидор, майонез, чеснок, сыр)', 2, 'Горячее'),
                $this->dish(2, 'Баклажаны с помидором (баклажан, помидор, майонез, чеснок, сыр)', 2, 'Горячее'),
            ],
        );

        $this->assertAmbiguousIds($lines[0], [1, 2]);
    }

    #[Test]
    public function single_word_inside_a_longer_name_matches_that_dish(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('Кальмарик', ['2026-08-13'])],
            [
                $this->dish(14, 'Салат "Кальмарик"', 3, 'Салаты'),
                $this->dish(15, 'Кальмары в сметанном соусе', 1, 'Горячее'),
            ],
        );

        $this->assertCount(1, $lines);
        $this->assertSame(SchedulePhotoLineDecision::Matched, $lines[0]->decision);
        $this->assertSame(14, $lines[0]->dish?->id);
        $this->assertSame('Салат "Кальмарик"', $lines[0]->dish?->name);
        $this->assertSame([], $lines[0]->candidates);
    }

    #[Test]
    public function single_word_shared_by_two_purees_stays_ambiguous(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('пюре', ['2026-08-13'])],
            [
                $this->dish(11, 'Картофельное пюре', 2, 'Гарнир'),
                $this->dish(12, 'Картофельное пюре с молоком', 2, 'Гарнир'),
            ],
        );

        $this->assertAmbiguousIds($lines[0], [11, 12]);
    }

    #[Test]
    public function word_that_appears_only_inside_parentheses_stays_not_found(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('яйцо', ['2026-08-13'])],
            [
                $this->dish(20, 'Салат "Кальмарик" (кальмар, крабовые палочки, яйцо)', 3, 'Салаты'),
                $this->dish(21, 'Салат с ветчиной (ветчина, яйцо, свежий огурец, сыр, майонез)', 3, 'Салаты'),
            ],
        );

        $this->assertUnresolved($lines[0], SchedulePhotoLineDecision::NotFound);
    }

    #[Test]
    public function semicolon_list_strips_trailing_period_and_splits(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('овощи на пару; горошница.', ['2026-08-13'])],
            [
                $this->dish(4, 'Овощи на пару', 2, 'Гарнир'),
                $this->dish(5, 'Горошница', 2, 'Гарнир'),
            ],
        );

        $this->assertSame(
            [
                ['овощи на пару', 4, 'Овощи на пару'],
                ['горошница', 5, 'Горошница'],
            ],
            $this->matchedPairs($lines),
        );
    }

    #[Test]
    public function whole_catalog_name_is_not_split_into_shorter_dishes(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('пюре булгур', ['2026-08-13'])],
            [
                $this->dish(1, 'Пюре', 2, 'Гарнир'),
                $this->dish(2, 'Булгур', 2, 'Гарнир'),
                $this->dish(9, 'Пюре булгур', 2, 'Гарнир'),
            ],
        );

        $this->assertCount(1, $lines);
        $this->assertSame(SchedulePhotoLineDecision::Matched, $lines[0]->decision);
        $this->assertSame(9, $lines[0]->dish?->id);
        $this->assertSame('пюре булгур', $lines[0]->rawTitle);
    }

    #[Test]
    public function comma_keeps_a_single_catalog_dish_with_the_same_words(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('рис, с овощами', ['2026-08-13'])],
            [
                $this->dish(6, 'Рис', 2, 'Гарнир'),
                $this->dish(7, 'Рис с овощами', 2, 'Гарнир'),
            ],
        );

        $this->assertCount(1, $lines);
        $this->assertSame(7, $lines[0]->dish?->id);
    }

    #[Test]
    public function dotted_abbreviation_is_not_treated_as_a_truncated_ending(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('макароны, карт. с зеленью.', ['2026-08-13'])],
            [
                $this->dish(8, 'Макароны', 2, 'Гарнир'),
                $this->dish(9, 'Картофель с зеленью', 2, 'Гарнир'),
            ],
        );

        $this->assertCount(2, $lines);
        $this->assertSame(
            [['макароны', 8, 'Макароны']],
            $this->matchedPairs([$lines[0]]),
        );
        $this->assertSame('карт. с зеленью', $lines[1]->rawTitle);
        $this->assertUnresolved($lines[1], SchedulePhotoLineDecision::NotFound);
        $this->assertSame('карт. с зеленью', $lines[1]->aliasFragment);
        $this->assertSame(['2026-08-13'], $lines[1]->dates);
    }

    #[Test]
    public function partial_comma_list_keeps_the_matched_dish_and_the_missing_piece(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('макароны, карт. с зеленью.', ['2026-08-13'])],
            [$this->dish(8, 'Макароны', 2, 'Гарнир')],
        );

        $this->assertCount(2, $lines);
        $this->assertSame(
            [['макароны', 8, 'Макароны']],
            $this->matchedPairs([$lines[0]]),
        );
        $this->assertSame('карт. с зеленью', $lines[1]->rawTitle);
        $this->assertUnresolved($lines[1], SchedulePhotoLineDecision::NotFound);
        $this->assertSame('карт. с зеленью', $lines[1]->aliasFragment);
        $this->assertSame(['2026-08-13'], $lines[0]->dates);
        $this->assertSame(['2026-08-13'], $lines[1]->dates);
    }

    #[Test]
    public function semicolon_list_keeps_the_matched_dish_and_the_unknown_piece(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('овощи на пару; рис от', ['2026-08-13'])],
            [
                $this->dish(4, 'Овощи на пару (брокколи, цветная капуста)', 2, 'Гарнир'),
                $this->dish(6, 'Рис', 2, 'Гарнир'),
            ],
        );

        $this->assertCount(2, $lines);
        $this->assertSame(
            [['овощи на пару', 4, 'Овощи на пару (брокколи, цветная капуста)']],
            $this->matchedPairs([$lines[0]]),
        );
        $this->assertSame('рис от', $lines[1]->rawTitle);
        $this->assertUnresolved($lines[1], SchedulePhotoLineDecision::NotFound);
        $this->assertSame('рис от', $lines[1]->aliasFragment);
        $this->assertSame(['2026-08-13'], $lines[1]->dates);
    }

    #[Test]
    public function punctuation_list_splits_every_chunk_when_one_dish_is_known(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('суп, хз, фигня', ['2026-08-13'])],
            [$this->dish(4, 'Суп', 3, 'Супы')],
        );

        $this->assertCount(3, $lines);
        $this->assertSame(
            [['суп', 4, 'Суп']],
            $this->matchedPairs([$lines[0]]),
        );
        $this->assertSame('хз', $lines[1]->rawTitle);
        $this->assertUnresolved($lines[1], SchedulePhotoLineDecision::NotFound);
        $this->assertSame('хз', $lines[1]->aliasFragment);
        $this->assertSame('фигня', $lines[2]->rawTitle);
        $this->assertUnresolved($lines[2], SchedulePhotoLineDecision::NotFound);
        $this->assertSame('фигня', $lines[2]->aliasFragment);
    }

    #[Test]
    public function punctuation_list_keeps_a_matched_dish_beside_an_ambiguous_chunk(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('овощи на пару; рис', ['2026-08-13'])],
            [
                $this->dish(4, 'Овощи на пару', 2, 'Гарнир'),
                $this->dish(6, 'Рис', 2, 'Гарнир'),
                $this->dish(7, 'Рис', 8, 'Горячее'),
            ],
        );

        $this->assertCount(2, $lines);
        $this->assertSame(
            [['овощи на пару', 4, 'Овощи на пару']],
            $this->matchedPairs([$lines[0]]),
        );
        $this->assertSame('рис', $lines[1]->rawTitle);
        $this->assertAmbiguousIds($lines[1], [6, 7]);
        $this->assertNull($lines[1]->aliasFragment);
    }

    #[Test]
    public function segment_uses_catalog_name_before_alias(): void
    {
        $lines = $this->retriever(<<<'MD'
| OCR | Канон |
|-----|-------|
| пюре | Картофельное пюре |
MD)->retrieve(
            [new SchedulePhotoObservationRecord('пюре булгур', ['2026-08-13'])],
            [
                $this->dish(1, 'Пюре', 2, 'Гарнир'),
                $this->dish(2, 'Булгур', 2, 'Гарнир'),
                $this->dish(3, 'Картофельное пюре', 2, 'Гарнир'),
            ],
        );

        $this->assertSame(
            [
                ['пюре', 1, 'Пюре'],
                ['булгур', 2, 'Булгур'],
            ],
            $this->matchedPairs($lines),
        );
    }

    #[Test]
    public function unknown_segment_can_use_an_existing_alias(): void
    {
        $lines = $this->retriever(<<<'MD'
| OCR | Канон |
|-----|-------|
| карт. с зеленью | Картофель с зеленью |
MD)->retrieve(
            [new SchedulePhotoObservationRecord('макароны, карт. с зеленью.', ['2026-08-13'])],
            [
                $this->dish(8, 'Макароны', 2, 'Гарнир'),
                $this->dish(9, 'Картофель с зеленью', 2, 'Гарнир'),
            ],
        );

        $this->assertSame(
            [
                ['макароны', 8, 'Макароны'],
                ['карт. с зеленью', 9, 'Картофель с зеленью'],
            ],
            $this->matchedPairs($lines),
        );
    }

    #[Test]
    public function several_catalog_covers_stay_unresolved(): void
    {
        $lines = $this->retriever('')->retrieve(
            [new SchedulePhotoObservationRecord('овощи на пару горошница', ['2026-08-13'])],
            [
                $this->dish(1, 'Овощи', 2, 'Гарнир'),
                $this->dish(2, 'Овощи на пару', 2, 'Гарнир'),
                $this->dish(3, 'Горошница', 2, 'Гарнир'),
                $this->dish(4, 'На пару горошница', 2, 'Гарнир'),
            ],
        );

        $this->assertCount(1, $lines);
        $this->assertUnresolved($lines[0], SchedulePhotoLineDecision::NotFound);
        $this->assertNull($lines[0]->aliasFragment);
        $this->assertStringContainsString('несколькими наборами', (string) $lines[0]->reason);
    }

    /**
     * @param  list<SchedulePhotoRetrievedLineRecord>  $lines
     * @return list<array{0: string, 1: int, 2: string}>
     */
    private function matchedPairs(array $lines): array
    {
        $pairs = [];
        foreach ($lines as $line) {
            $this->assertSame(SchedulePhotoLineDecision::Matched, $line->decision);
            $pairs[] = [$line->rawTitle, $line->dish?->id, $line->dish?->name];
        }

        return $pairs;
    }

    private function retriever(string $markdown): SchedulePhotoLineRetriever
    {
        $reader = $this->createStub(SchedulePhotoAliasesReaderInterface::class);
        $reader->method('readMarkdown')->willReturn($markdown);
        $dictionary = new MarkdownSchedulePhotoAliasDictionary($reader);

        return new SchedulePhotoLineRetriever(
            $dictionary,
            new SchedulePhotoScopeDishLookup($dictionary),
            new SchedulePhotoObservationAggregator($dictionary),
        );
    }

    private function dish(
        int $id,
        string $name,
        int $categoryId,
        string $categoryName,
    ): SchedulePhotoCatalogScopeDishDto {
        return new SchedulePhotoCatalogScopeDishDto($id, $name, $categoryId, $categoryName);
    }

    private function assertUnresolved(
        SchedulePhotoRetrievedLineRecord $line,
        SchedulePhotoLineDecision $decision,
    ): void {
        $this->assertSame($decision, $line->decision);
        $this->assertNull($line->dish);
        $this->assertSame([], $line->candidates);
    }

    /**
     * @param  list<int>  $expectedIds
     */
    private function assertAmbiguousIds(SchedulePhotoRetrievedLineRecord $line, array $expectedIds): void
    {
        $this->assertSame(SchedulePhotoLineDecision::Ambiguous, $line->decision);
        $this->assertNull($line->dish);
        $ids = array_map(
            static fn (SchedulePhotoCatalogScopeDishDto $dish): int => $dish->id,
            $line->candidates,
        );
        sort($ids);
        $sortedExpected = $expectedIds;
        sort($sortedExpected);
        $this->assertSame($sortedExpected, $ids);
    }
}
