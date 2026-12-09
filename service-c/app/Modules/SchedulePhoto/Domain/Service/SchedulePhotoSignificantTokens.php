<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Domain\Service;

use App\Modules\SchedulePhoto\Application\Port\SchedulePhotoAliasDictionaryInterface;

/**
 * Значимые слова названия: без веса и цены, без регистра, кавычек и ё/е.
 */
final class SchedulePhotoSignificantTokens
{
    /**
     * Вес и цена не входят в значимые слова: «100 г», «0,5 л», «75 ₽», «75 руб».
     */
    private const MEASURE_PATTERN = '/(^|\s)\d+(?:[.,]\d+)?\s*(?:граммов|грамма|грамм|гр|кг|мл|г|л|₽|руб\.?|р\.?)(?=\s|$)/u';

    public function __construct(
        private readonly SchedulePhotoAliasDictionaryInterface $aliasDictionary,
    ) {}

    /**
     * Слова слева направо. Пустой набор не сопоставляется.
     *
     * @return list<string>
     */
    public function ordered(string $value): array
    {
        return $this->tokens($value);
    }

    /**
     * Тот же набор, порядок не важен.
     *
     * @return list<string>
     */
    public function sorted(string $value): array
    {
        $tokens = $this->tokens($value);
        sort($tokens, SORT_STRING);

        return array_values($tokens);
    }

    /**
     * @return list<string>
     */
    private function tokens(string $value): array
    {
        $normalized = $this->aliasDictionary->normalizeKey($value);
        if ($normalized === '') {
            return [];
        }

        $withoutMeasure = preg_replace(self::MEASURE_PATTERN, '$1', $normalized);
        $collapsed = trim(preg_replace('/\s+/u', ' ', $withoutMeasure ?? $normalized) ?? $normalized);
        preg_match_all('/[\p{L}\p{N}]+(?:-[\p{L}\p{N}]+)*/u', $collapsed, $matches);

        return array_values($matches[0] ?? []);
    }
}
