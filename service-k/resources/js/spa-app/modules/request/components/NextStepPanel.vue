<script setup>
/**
 * Что происходит сейчас и нужно ли действие покупателя.
 * Подписи действий приходят готовыми с API.
 */
defineProps({
    nextStep: {
        type: Object,
        required: true,
    },
});
</script>

<template>
    <section
        class="rounded-2xl border p-4 shadow-sm sm:p-6"
        :class="nextStep.buyerActionRequired
            ? 'border-amber-200 bg-amber-50'
            : 'border-stone-200 bg-white'"
    >
        <h2 class="text-base font-semibold text-slate-900">
            Что происходит сейчас
        </h2>
        <p class="mt-2 text-sm leading-6 text-slate-700">
            {{ nextStep.summary }}
        </p>

        <div
            v-if="nextStep.buyerActionRequired"
            class="mt-4"
        >
            <p class="text-sm font-medium text-amber-950">
                От вас сейчас нужно:
            </p>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm leading-6 text-amber-950">
                <li
                    v-for="action in nextStep.buyerActions"
                    :key="action.code"
                >
                    {{ action.label }}
                </li>
            </ul>
        </div>
        <p
            v-else
            class="mt-3 text-sm text-slate-600"
        >
            Дополнительных действий от покупателя сейчас не требуется.
        </p>
    </section>
</template>
