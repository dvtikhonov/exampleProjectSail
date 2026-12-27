/**
 * Точка входа SPA service-k: Vue 3 + Vue Router.
 *
 * Главная страница публичная: вход и Sanctum-guard не используются.
 * Сбой рендера показывает тот же экран, что и ошибка загрузки заявки.
 */
import '../../css/app.css';
import { createApp } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import App from './App.vue';
import RequestPage from './modules/request/pages/RequestPage.vue';
import FatalErrorPage from './shared/pages/FatalErrorPage.vue';
import NotFoundPage from './shared/pages/NotFoundPage.vue';

const SPA_ROOT_SELECTOR = '#spa-app';

const router = createRouter({
    history: createWebHistory(),
    routes: [
        { path: '/', name: 'request', component: RequestPage },
        { path: '/:pathMatch(.*)*', name: 'not-found', component: NotFoundPage },
    ],
});

/** @type {import('vue').App | null} */
let spaApp = null;

/** @type {boolean} */
let fatalErrorShown = false;

/**
 * Корневой узел SPA из Blade-шаблона.
 *
 * @returns {HTMLElement|null}
 */
function spaRoot() {
    const root = document.querySelector(SPA_ROOT_SELECTOR);

    return root instanceof HTMLElement ? root : null;
}

/**
 * Показывает экран «Не удалось открыть заявку», если рендер SPA упал.
 * Повторный вызов не монтирует запасной экран второй раз.
 *
 * @param {unknown} err
 * @param {import('vue').ComponentPublicInstance | null} _instance
 * @param {string} info
 */
function handleSpaError(err, _instance, info) {
    console.error(err, info);

    if (fatalErrorShown) {
        return;
    }

    fatalErrorShown = true;

    queueMicrotask(() => {
        const root = spaRoot();

        if (!root) {
            return;
        }

        if (spaApp) {
            try {
                spaApp.unmount();
            } catch {
                root.replaceChildren();
            }

            spaApp = null;
        } else {
            root.replaceChildren();
        }

        createApp(FatalErrorPage).mount(root);
    });
}

/**
 * Монтирует SPA и подключает глобальный обработчик ошибок Vue.
 */
function mountSpa() {
    const app = createApp(App);
    spaApp = app;

    app.use(router);
    app.config.errorHandler = handleSpaError;

    try {
        app.mount(SPA_ROOT_SELECTOR);
    } catch (err) {
        handleSpaError(err, null, 'mount');
    }
}

mountSpa();
