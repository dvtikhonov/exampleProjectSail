<script setup>
/**
 * Публичная страница заявки: статусы, реквизиты, позиции, итог и счёт.
 * Вход не требуется. Демо-пресет читается из query `demo`.
 */
import LoadingSpinner from '../../../shared/components/LoadingSpinner.vue';
import RequestOpenError from '../../../shared/components/RequestOpenError.vue';
import DemoSwitcher from '../../demo/components/DemoSwitcher.vue';
import InvoiceDownload from '../../invoice/components/InvoiceDownload.vue';
import OfferLines from '../../offer/components/OfferLines.vue';
import OfferTotals from '../../offer/components/OfferTotals.vue';
import NextStepPanel from '../components/NextStepPanel.vue';
import PayerDetails from '../components/PayerDetails.vue';
import RequestHero from '../components/RequestHero.vue';
import StatusTimeline from '../components/StatusTimeline.vue';
import { useCurrentRequest } from '../composables/useCurrentRequest';

const {
    request,
    isLoading,
    error,
    demo,
    selectDemo,
    resetDemo,
    reload,
} = useCurrentRequest();
</script>

<template>
    <div class="mx-auto flex min-h-dvh w-full max-w-6xl flex-col gap-4 px-4 py-6 sm:gap-5 sm:py-8">
        <div
            v-if="isLoading && !request"
            class="flex flex-1 items-center justify-center py-24"
        >
            <LoadingSpinner label="Загружаем заявку…" />
        </div>

        <RequestOpenError
            v-else-if="error || !request"
            :message="error || 'Не удалось загрузить заявку.'"
            @retry="reload"
            @reset="resetDemo"
        />

        <template v-else-if="request">
            <p
                v-if="isLoading"
                class="text-center text-xs text-slate-500"
            >
                Обновляем состояние…
            </p>

            <RequestHero :request="request" />
            <NextStepPanel :next-step="request.nextStep" />
            <StatusTimeline :steps="request.timeline" />
            <PayerDetails :payer="request.payer" />
            <OfferLines :lines="request.lines" />
            <OfferTotals :totals="request.totals" />
            <InvoiceDownload :invoice="request.invoice" />
            <DemoSwitcher
                :presets="request.availablePresets"
                :current="request.demo || demo"
                :disabled="isLoading"
                @select="selectDemo"
            />
        </template>
    </div>
</template>
