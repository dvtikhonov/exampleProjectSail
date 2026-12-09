<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Сырые наблюдения OCR на прогоне SchedulePhoto.
 *
 * Таблица schedule_photo_runs есть только в service-c.
 * Применять migrate только после явного согласия (см. migration.mdc).
 * PHPUnit на sail_db_testing подхватывает файл через RefreshDatabase.
 */
return new class extends Migration
{
    /**
     * Добавляет nullable JSON observations.
     */
    public function up(): void
    {
        Schema::table('schedule_photo_runs', function (Blueprint $table): void {
            $table->json('observations')->nullable()->after('discarded');
        });
    }

    /**
     * Убирает колонку observations.
     */
    public function down(): void
    {
        Schema::table('schedule_photo_runs', function (Blueprint $table): void {
            $table->dropColumn('observations');
        });
    }
};
