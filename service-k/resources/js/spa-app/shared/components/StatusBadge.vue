<script setup>
/**
 * Компактный бейдж статуса. Цвет задаётся тоном, текст приходит с API.
 */
import { computed } from 'vue';

const props = defineProps({
    label: {
        type: String,
        required: true,
    },
    tone: {
        type: String,
        default: 'slate',
        validator: (value) => ['slate', 'sky', 'amber', 'teal', 'indigo', 'emerald', 'rose'].includes(value),
    },
});

const toneClass = computed(() => ({
    slate: 'bg-slate-100 text-slate-800 ring-slate-200',
    sky: 'bg-sky-50 text-sky-800 ring-sky-200',
    amber: 'bg-amber-50 text-amber-900 ring-amber-200',
    teal: 'bg-teal-50 text-teal-900 ring-teal-200',
    indigo: 'bg-indigo-50 text-indigo-900 ring-indigo-200',
    emerald: 'bg-emerald-50 text-emerald-900 ring-emerald-200',
    rose: 'bg-rose-50 text-rose-900 ring-rose-200',
}[props.tone]));
</script>

<template>
    <span
        class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset"
        :class="toneClass"
    >
        {{ label }}
    </span>
</template>
