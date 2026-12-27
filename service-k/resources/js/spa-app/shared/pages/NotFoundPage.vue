<script setup>
/**
 * Экран неизвестного клиентского пути кабинета.
 * Адрес остаётся исходным, чтобы ошибочную ссылку было видно при отладке.
 */
import { computed } from 'vue';
import { RouterLink, useRoute } from 'vue-router';

const route = useRoute();

const requestedPath = computed(() => route.fullPath);
</script>

<template>
    <div class="mx-auto flex min-h-dvh w-full max-w-2xl flex-col justify-center px-4 py-6 sm:py-8">
        <section class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm sm:p-6">
            <p class="text-xs font-medium uppercase tracking-[0.18em] text-teal-700">
                Кабинет покупателя
            </p>
            <h1 class="mt-2 text-2xl font-semibold tracking-tight text-slate-900 sm:text-3xl">
                Страница не найдена
            </h1>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-600">
                По этому адресу нет страницы кабинета. Проверьте ссылку или откройте учебную заявку.
            </p>
            <p class="mt-4 break-all rounded-xl bg-stone-50 px-4 py-3 font-mono text-sm text-slate-800">
                {{ requestedPath }}
            </p>
            <div class="mt-4">
                <RouterLink
                    :to="{ name: 'request' }"
                    class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-slate-900 px-4 py-3 text-sm font-semibold text-white sm:w-auto sm:py-2"
                >
                    Открыть заявку
                </RouterLink>
            </div>
        </section>
    </div>
</template>
