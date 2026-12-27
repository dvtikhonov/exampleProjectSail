<?php

declare(strict_types=1);

namespace App\Modules\Shared\Http\Requests;

use App\Modules\Shared\Enums\DemoPreset;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Валидирует общий query-параметр demo для публичных роутов кабинета.
 */
final class DemoPresetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'demo' => ['sometimes', 'nullable', 'bail', 'string', Rule::in(DemoPreset::values())],
        ];
    }

    /**
     * Сообщения валидации на русском.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'demo.string' => 'Параметр demo должен быть строкой.',
            'demo.in' => 'Неизвестный демо-пресет. Допустимы: '.implode(', ', DemoPreset::values()).'.',
        ];
    }

    /**
     * Пресет из query или значение по умолчанию.
     */
    public function preset(): DemoPreset
    {
        $demo = $this->validated('demo');

        if (! is_string($demo) || $demo === '') {
            return DemoPreset::default();
        }

        return DemoPreset::from($demo);
    }
}
