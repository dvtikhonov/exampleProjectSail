<script setup>
/**
 * Шкала обработки заявки: пройденные, текущий и будущие этапы.
 */
defineProps({
    steps: {
        type: Array,
        required: true,
    },
});

function markerClass(state) {
    if (state === 'done') {
        return 'border-teal-600 bg-teal-600 text-white';
    }

    if (state === 'current') {
        return 'border-amber-500 bg-amber-50 text-amber-900 ring-4 ring-amber-100';
    }

    return 'border-stone-300 bg-white text-stone-400';
}

function labelClass(state) {
    if (state === 'current') {
        return 'font-semibold text-slate-900';
    }

    if (state === 'done') {
        return 'font-medium text-slate-800';
    }

    return 'text-slate-500';
}
</script>

<template>
    <section class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm sm:p-6">
        <h2 class="text-base font-semibold text-slate-900">
            Этапы обработки
        </h2>
        <p class="mt-1 text-sm text-slate-600">
            Оплата идёт отдельно и сама по себе этапы не двигает.
        </p>

        <ol class="mt-5 space-y-0 md:grid md:grid-cols-6 md:gap-2 md:space-y-0">
            <li
                v-for="(step, index) in steps"
                :key="step.status"
                class="relative flex gap-3 pb-6 last:pb-0 md:flex-col md:items-center md:pb-0 md:text-center"
            >
                <div class="relative flex w-8 shrink-0 flex-col items-center md:w-full">
                    <span
                        class="relative z-10 flex h-8 w-8 shrink-0 items-center justify-center rounded-full border text-xs font-semibold"
                        :class="markerClass(step.state)"
                    >
                        {{ index + 1 }}
                    </span>
                    <span
                        v-if="index < steps.length - 1"
                        class="absolute left-1/2 top-4 hidden h-px w-full bg-stone-200 md:block"
                        aria-hidden="true"
                    />
                    <span
                        v-if="index < steps.length - 1"
                        class="absolute top-8 bottom-[-1.5rem] w-px bg-stone-200 md:hidden"
                        aria-hidden="true"
                    />
                </div>
                <div class="min-w-0 pt-0.5 md:pt-3">
                    <p
                        class="text-sm leading-5"
                        :class="labelClass(step.state)"
                    >
                        {{ step.label }}
                    </p>
                    <p class="mt-1 hidden text-xs leading-5 text-slate-500 lg:block">
                        {{ step.description }}
                    </p>
                </div>
            </li>
        </ol>
    </section>
</template>
