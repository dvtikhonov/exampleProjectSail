<script setup>
/**
 * Позиции заявки: исходное наименование клиента и предложение поставщика.
 * На широком экране — таблица, на телефоне — карточки.
 * Пустой список показывает блок «Позиций пока нет».
 */
import StatusBadge from '../../../shared/components/StatusBadge.vue';
import { formatQuantity } from '../../../shared/utils/formatters';

defineProps({
    lines: {
        type: Array,
        required: true,
    },
});

function isPending(line) {
    return line.status === 'pending';
}

function priceOrDash(value) {
    return value ?? '—';
}
</script>

<template>
    <section class="rounded-2xl border border-stone-200 bg-white shadow-sm">
        <div class="border-b border-stone-100 px-4 py-4 sm:px-6">
            <h2 class="text-base font-semibold text-slate-900">
                Позиции заявки
            </h2>
        </div>

        <div
            v-if="lines.length === 0"
            class="px-4 py-10 text-center sm:px-6"
        >
            <p class="text-sm leading-6 text-slate-600">
                Позиций пока нет
            </p>
        </div>

        <div
            v-else
            class="hidden overflow-x-auto md:block"
        >
            <table class="min-w-full text-left text-sm">
                <thead class="bg-stone-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3 font-medium sm:px-6">
                            №
                        </th>
                        <th class="px-4 py-3 font-medium">
                            Заявка покупателя
                        </th>
                        <th class="px-4 py-3 font-medium">
                            Предложение поставщика
                        </th>
                        <th class="px-4 py-3 font-medium">
                            Кол-во
                        </th>
                        <th class="px-4 py-3 font-medium">
                            Цена
                        </th>
                        <th class="px-4 py-3 font-medium">
                            Сумма
                        </th>
                        <th class="px-4 py-3 font-medium sm:pr-6">
                            Срок
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="line in lines"
                        :key="line.id"
                        class="border-t border-stone-100 align-top"
                        :class="isPending(line) ? 'bg-amber-50/60' : 'bg-white'"
                    >
                        <td class="px-4 py-4 font-medium text-slate-500 sm:px-6">
                            {{ line.id }}
                        </td>
                        <td class="max-w-xs px-4 py-4">
                            <p class="break-words font-medium leading-6 text-slate-900">
                                {{ line.clientName }}
                            </p>
                            <div class="mt-2">
                                <StatusBadge
                                    :label="line.statusLabel"
                                    :tone="isPending(line) ? 'amber' : 'teal'"
                                />
                            </div>
                        </td>
                        <td class="max-w-xs px-4 py-4">
                            <template v-if="!isPending(line)">
                                <p class="break-words leading-6 text-slate-900">
                                    {{ line.supplierName }}
                                </p>
                                <p class="mt-1 font-mono text-xs text-slate-500">
                                    {{ line.supplierSku }}
                                </p>
                            </template>
                            <p
                                v-else
                                class="text-sm leading-6 text-amber-900"
                            >
                                Предложение ещё не подобрано
                            </p>
                        </td>
                        <td class="whitespace-nowrap px-4 py-4 text-slate-800">
                            {{ formatQuantity(line.quantity, line.unit) }}
                        </td>
                        <td class="whitespace-nowrap px-4 py-4 text-slate-800">
                            {{ isPending(line) ? '—' : priceOrDash(line.unitPriceFormatted) }}
                        </td>
                        <td class="whitespace-nowrap px-4 py-4 font-medium text-slate-900">
                            {{ isPending(line) ? '—' : priceOrDash(line.lineTotalFormatted) }}
                        </td>
                        <td class="px-4 py-4 text-slate-600 sm:pr-6">
                            {{ line.shippingEta ?? '—' }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <ul
            v-if="lines.length > 0"
            class="divide-y divide-stone-100 md:hidden"
        >
            <li
                v-for="line in lines"
                :key="line.id"
                class="px-4 py-4"
                :class="isPending(line) ? 'bg-amber-50/70' : 'bg-white'"
            >
                <div class="flex items-start justify-between gap-3">
                    <p class="text-xs font-medium uppercase tracking-wide text-slate-500">
                        Позиция {{ line.id }}
                    </p>
                    <StatusBadge
                        :label="line.statusLabel"
                        :tone="isPending(line) ? 'amber' : 'teal'"
                    />
                </div>

                <p class="mt-2 break-words text-sm font-semibold leading-6 text-slate-900">
                    {{ line.clientName }}
                </p>
                <p class="mt-1 text-xs uppercase tracking-wide text-slate-500">
                    В заявке покупателя
                </p>

                <div class="mt-3 rounded-xl bg-stone-50 px-3 py-3">
                    <p class="text-xs uppercase tracking-wide text-slate-500">
                        Предложение поставщика
                    </p>
                    <template v-if="!isPending(line)">
                        <p class="mt-1 break-words text-sm leading-6 text-slate-900">
                            {{ line.supplierName }}
                        </p>
                        <p class="mt-1 font-mono text-xs text-slate-500">
                            Артикул {{ line.supplierSku }}
                        </p>
                    </template>
                    <p
                        v-else
                        class="mt-1 text-sm leading-6 text-amber-900"
                    >
                        Ожидает подбора. Цена появится после предложения поставщика.
                    </p>
                </div>

                <dl class="mt-3 grid grid-cols-2 gap-2 text-sm">
                    <div>
                        <dt class="text-xs text-slate-500">
                            Количество
                        </dt>
                        <dd class="mt-0.5 text-slate-900">
                            {{ formatQuantity(line.quantity, line.unit) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">
                            Цена
                        </dt>
                        <dd class="mt-0.5 text-slate-900">
                            {{ isPending(line) ? '—' : priceOrDash(line.unitPriceFormatted) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">
                            Сумма
                        </dt>
                        <dd class="mt-0.5 font-medium text-slate-900">
                            {{ isPending(line) ? '—' : priceOrDash(line.lineTotalFormatted) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">
                            Срок отгрузки
                        </dt>
                        <dd class="mt-0.5 text-slate-900">
                            {{ line.shippingEta ?? '—' }}
                        </dd>
                    </div>
                </dl>
            </li>
        </ul>
    </section>
</template>
