<script setup>
/**
 * Итог по оценённым позициям. Pending-строки в сумму не входят.
 * Пояснение totals.note показывается под суммой.
 */
import { formatMatchProgress } from '../../../shared/utils/formatters';

defineProps({
    totals: {
        type: Object,
        required: true,
    },
});
</script>

<template>
    <section class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm sm:p-6">
        <h2 class="text-base font-semibold text-slate-900">
            Итог по оценённым позициям
        </h2>
        <div class="mt-4 flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-xs uppercase tracking-wide text-slate-500">
                    Подобрано {{ formatMatchProgress(totals.processedCount, totals.totalCount) }}
                </p>
                <p class="mt-1 text-3xl font-semibold tracking-tight text-slate-900">
                    {{ totals.matchedTotalFormatted }}
                </p>
            </div>
            <span
                v-if="totals.isPreliminary"
                class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-900 ring-1 ring-inset ring-amber-200"
            >
                Сумма предварительная
            </span>
        </div>
        <p
            v-if="totals.note"
            class="mt-4 text-sm leading-6 text-slate-600"
        >
            {{ totals.note }}
        </p>
    </section>
</template>
