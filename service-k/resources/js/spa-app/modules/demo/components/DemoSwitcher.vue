<script setup>
/**
 * Переключатель учебных сценариев. Это не действие покупателя.
 */
defineProps({
    presets: {
        type: Array,
        required: true,
    },
    current: {
        type: String,
        required: true,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['select']);
</script>

<template>
    <section class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-4 sm:p-6">
        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">
            Демо-режим
        </p>
        <h2 class="mt-1 text-base font-semibold text-slate-900">
            Переключатель состояний
        </h2>
        <p class="mt-1 text-sm leading-6 text-slate-600">
            Меняет учебный сценарий заявки. Это служебный элемент прототипа, а не действие покупателя.
        </p>

        <div class="mt-4 grid gap-2">
            <button
                v-for="preset in presets"
                :key="preset.value"
                type="button"
                class="rounded-xl border px-3 py-3 text-left text-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60"
                :class="preset.value === current
                    ? 'border-slate-900 bg-white font-semibold text-slate-900 shadow-sm'
                    : 'border-slate-200 bg-white/70 text-slate-700 hover:border-slate-400'"
                :disabled="disabled"
                :aria-pressed="preset.value === current"
                @click="emit('select', preset.value)"
            >
                {{ preset.label }}
            </button>
        </div>
    </section>
</template>
