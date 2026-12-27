<script setup>
/**
 * Скачивание учебного счёта через blob, чтобы 409 оставался на странице заявки.
 * Пометка invoice.note показывается, если поле непустое.
 */
import { toRef } from 'vue';
import { useInvoiceDownload } from '../composables/useInvoiceDownload';

const props = defineProps({
    invoice: {
        type: Object,
        required: true,
    },
});

const {
    isDownloading,
    downloadError,
    download,
} = useInvoiceDownload(toRef(props, 'invoice'));
</script>

<template>
    <section class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm sm:p-6">
        <h2 class="text-base font-semibold text-slate-900">
            Счёт
        </h2>

        <dl class="mt-4 grid gap-3 sm:grid-cols-2">
            <div>
                <dt class="text-xs uppercase tracking-wide text-slate-500">
                    Номер счёта
                </dt>
                <dd class="mt-1 font-mono text-sm text-slate-900">
                    {{ invoice.number }}
                </dd>
            </div>
            <div>
                <dt class="text-xs uppercase tracking-wide text-slate-500">
                    Файл
                </dt>
                <dd class="mt-1 text-sm text-slate-900">
                    {{ invoice.filename }}
                </dd>
            </div>
        </dl>

        <p
            v-if="invoice.note"
            class="mt-4 text-sm leading-6 text-slate-600"
        >
            {{ invoice.note }}
        </p>

        <div class="mt-5">
            <button
                v-if="invoice.available && invoice.downloadUrl"
                type="button"
                class="inline-flex w-full items-center justify-center rounded-xl bg-teal-700 px-4 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-teal-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 focus-visible:ring-offset-2 disabled:cursor-wait disabled:opacity-70 sm:w-auto"
                :disabled="isDownloading"
                :aria-busy="isDownloading"
                @click="download"
            >
                {{ isDownloading ? 'Скачиваем…' : 'Скачать счёт' }}
            </button>
            <button
                v-else
                type="button"
                class="inline-flex w-full cursor-not-allowed items-center justify-center rounded-xl bg-stone-200 px-4 py-3 text-sm font-semibold text-stone-500 sm:w-auto"
                disabled
            >
                Скачать счёт
            </button>
            <p
                v-if="downloadError"
                class="mt-2 text-sm leading-6 text-rose-700"
                role="alert"
            >
                {{ downloadError }}
            </p>
            <p
                v-else-if="!invoice.available && invoice.unavailableReason"
                class="mt-2 text-sm leading-6 text-slate-600"
            >
                {{ invoice.unavailableReason }}
            </p>
        </div>
    </section>
</template>
