<script setup>
/**
 * Шапка заявки: номер, две независимые шкалы статусов и прогресс подбора.
 */
import { computed } from 'vue';
import StatusBadge from '../../../shared/components/StatusBadge.vue';
import { formatMatchProgress } from '../../../shared/utils/formatters';

const props = defineProps({
    request: {
        type: Object,
        required: true,
    },
});

const processingTone = computed(() => ({
    received: 'slate',
    matching: 'sky',
    offer_partial: 'amber',
    offer_ready: 'teal',
    fulfilling: 'indigo',
    shipped: 'emerald',
}[props.request.processingStatus] ?? 'slate'));

const paymentTone = computed(() => (
    props.request.paymentStatus === 'paid' ? 'emerald' : 'rose'
));
</script>

<template>
    <header class="overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm">
        <div class="border-b border-stone-100 bg-slate-900 px-4 py-5 text-white sm:px-6">
            <p class="text-xs font-medium uppercase tracking-[0.18em] text-teal-200">
                Кабинет покупателя
            </p>
            <div class="mt-2 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight sm:text-3xl">
                        Заявка №{{ request.number }}
                    </h1>
                    <p class="mt-1 max-w-2xl text-sm leading-6 text-slate-300">
                        {{ request.processingStatusDescription }}
                    </p>
                </div>
                <p class="text-sm text-slate-300">
                    Подобрано
                    <span class="font-semibold text-white">
                        {{ formatMatchProgress(request.processedCount, request.totalCount) }}
                    </span>
                </p>
            </div>
        </div>

        <div class="grid gap-3 px-4 py-4 sm:grid-cols-2 sm:px-6">
            <div class="rounded-xl bg-stone-50 px-4 py-3">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">
                    Обработка заявки
                </p>
                <div class="mt-2">
                    <StatusBadge
                        :label="request.processingStatusLabel"
                        :tone="processingTone"
                    />
                </div>
            </div>
            <div class="rounded-xl bg-stone-50 px-4 py-3">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">
                    Оплата
                </p>
                <div class="mt-2">
                    <StatusBadge
                        :label="request.paymentStatusLabel"
                        :tone="paymentTone"
                    />
                </div>
            </div>
        </div>
    </header>
</template>
