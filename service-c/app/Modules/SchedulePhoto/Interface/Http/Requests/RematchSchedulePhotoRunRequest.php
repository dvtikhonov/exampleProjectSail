<?php

declare(strict_types=1);

namespace App\Modules\SchedulePhoto\Interface\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Валидация POST /api/food/admin/schedule-photo/runs/{id}/rematch.
 *
 * Тело пустое: повторное сопоставление читает наблюдения, уже лежащие на прогоне.
 */
class RematchSchedulePhotoRunRequest extends FormRequest
{
    /**
     * Разрешает запрос (роль — middleware food.order.admin:menu_manager).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
