<script setup>
/**
 * Запасной экран, если Vue не смог отрисовать SPA.
 * Повторяет сообщение страницы заявки и перезагружает документ.
 */
import RequestOpenError from '../components/RequestOpenError.vue';

function reloadPage() {
    window.location.reload();
}

function openDemoRequest() {
    window.location.assign('/');
}
</script>

<template>
    <div class="min-h-dvh bg-stone-100 text-slate-900">
        <div class="mx-auto flex min-h-dvh w-full max-w-6xl flex-col gap-4 px-4 py-6 sm:gap-5 sm:py-8">
            <RequestOpenError
                message="Не удалось загрузить заявку."
                @retry="reloadPage"
                @reset="openDemoRequest"
            />
        </div>
    </div>
</template>
