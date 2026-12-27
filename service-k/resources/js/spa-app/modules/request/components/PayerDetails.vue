<script setup>
/**
 * Реквизиты плательщика. Учебные данные помечены как вымышленные.
 */
defineProps({
    payer: {
        type: Object,
        required: true,
    },
});
</script>

<template>
    <section class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <h2 class="text-base font-semibold text-slate-900">
                Реквизиты плательщика
            </h2>
            <span
                v-if="payer.isFictional"
                class="rounded-full bg-stone-100 px-2.5 py-1 text-xs font-medium text-slate-600"
            >
                Вымышленные реквизиты
            </span>
        </div>

        <dl class="mt-4 grid gap-3 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <dt class="text-xs uppercase tracking-wide text-slate-500">
                    Организация
                </dt>
                <dd class="mt-1 text-sm font-medium text-slate-900">
                    {{ payer.name }}
                </dd>
            </div>
            <div>
                <dt class="text-xs uppercase tracking-wide text-slate-500">
                    ИНН
                </dt>
                <dd class="mt-1 font-mono text-sm text-slate-900">
                    {{ payer.inn }}
                </dd>
            </div>
            <div>
                <dt class="text-xs uppercase tracking-wide text-slate-500">
                    КПП
                </dt>
                <dd class="mt-1 font-mono text-sm text-slate-900">
                    {{ payer.kpp }}
                </dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs uppercase tracking-wide text-slate-500">
                    Адрес
                </dt>
                <dd class="mt-1 text-sm leading-6 text-slate-900">
                    {{ payer.address }}
                </dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs uppercase tracking-wide text-slate-500">
                    Email
                </dt>
                <dd class="mt-1 break-all text-sm text-slate-900">
                    {{ payer.email }}
                </dd>
            </div>
        </dl>

        <p
            v-if="payer.note"
            class="mt-4 text-sm leading-6 text-slate-600"
        >
            {{ payer.note }}
        </p>
    </section>
</template>
