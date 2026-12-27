<script setup>
/**
 * Экран ошибки открытия заявки.
 * Один и тот же текст используется на странице заявки и при сбое рендера SPA.
 */
defineProps({
    message: {
        type: String,
        default: 'Не удалось загрузить заявку.',
    },
});

defineEmits(['retry', 'reset']);
</script>

<template>
    <section class="rounded-2xl border border-rose-200 bg-white p-4 shadow-sm sm:p-6">
        <h1 class="text-lg font-semibold text-slate-900 sm:text-xl">
            Не удалось открыть заявку
        </h1>
        <p class="mt-2 break-words text-sm leading-6 text-slate-600">
            {{ message || 'Не удалось загрузить заявку.' }}
        </p>
        <div class="mt-4 flex flex-col gap-2 sm:flex-row sm:flex-wrap">
            <button
                type="button"
                class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-slate-900 px-4 py-3 text-sm font-semibold text-white sm:w-auto sm:py-2"
                @click="$emit('retry')"
            >
                Повторить
            </button>
            <button
                type="button"
                class="inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm font-semibold text-slate-800 sm:w-auto sm:py-2"
                @click="$emit('reset')"
            >
                Открыть учебную заявку
            </button>
        </div>
    </section>
</template>
