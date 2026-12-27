/**
 * Загрузка текущей заявки по query-параметру demo.
 */
import { computed, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { extractErrorMessage } from '../../../shared/utils/errors';
import { assertRequestSnapshot, fetchCurrentRequest } from '../api/requestApi';

const DEFAULT_DEMO = 'partial-unpaid';

/**
 * Vue Router при повторе ключа отдаёт массив; PHP/API берёт последнее значение.
 *
 * @param {unknown} value
 * @returns {unknown}
 */
function lastQueryValue(value) {
    if (!Array.isArray(value) || value.length === 0) {
        return value;
    }

    return value[value.length - 1];
}

/**
 * Приводит query `demo` к одной непустой строке, как API.
 *
 * @param {unknown} value
 * @returns {string|null}
 */
function demoQueryParam(value) {
    const normalized = lastQueryValue(value);

    return typeof normalized === 'string' && normalized !== '' ? normalized : null;
}

/**
 * @returns {{
 *   request: import('vue').Ref<object|null>,
 *   isLoading: import('vue').Ref<boolean>,
 *   error: import('vue').Ref<string|null>,
 *   demo: import('vue').ComputedRef<string>,
 *   selectDemo: (value: string) => Promise<void>,
 *   resetDemo: () => Promise<void>,
 *   reload: () => Promise<void>,
 * }}
 */
export function useCurrentRequest() {
    const route = useRoute();
    const router = useRouter();

    const request = ref(null);
    const isLoading = ref(true);
    const error = ref(null);

    let inFlight = false;
    let pendingReload = false;
    let disposed = false;

    const demo = computed(() => demoQueryParam(route.query.demo) ?? DEFAULT_DEMO);

    /**
     * @returns {string|null}
     */
    function currentDemoParam() {
        return demoQueryParam(route.query.demo);
    }

    async function reload() {
        if (disposed) {
            return;
        }

        if (inFlight) {
            pendingReload = true;

            return;
        }

        inFlight = true;
        isLoading.value = true;
        error.value = null;

        const requestedDemo = currentDemoParam();

        try {
            const data = await fetchCurrentRequest(requestedDemo);

            if (disposed) {
                return;
            }

            if (currentDemoParam() !== requestedDemo) {
                pendingReload = true;

                return;
            }

            assertRequestSnapshot(data);

            request.value = data;
        } catch (err) {
            if (disposed) {
                return;
            }

            if (currentDemoParam() !== requestedDemo) {
                pendingReload = true;

                return;
            }

            request.value = null;
            error.value = extractErrorMessage(err, 'Не удалось загрузить заявку.');
        } finally {
            inFlight = false;

            if (disposed) {
                return;
            }

            if (pendingReload) {
                pendingReload = false;
                await reload();

                return;
            }

            isLoading.value = false;
        }
    }

    /**
     * @param {string} value
     * @returns {Promise<void>}
     */
    async function selectDemo(value) {
        if (isLoading.value || value === demo.value) {
            return;
        }

        isLoading.value = true;

        try {
            await router.replace({
                query: {
                    ...route.query,
                    demo: value,
                },
            });
        } catch (err) {
            isLoading.value = false;
            error.value = extractErrorMessage(err, 'Не удалось открыть учебную заявку.');
        }
    }

    /**
     * @returns {Promise<void>}
     */
    async function resetDemo() {
        isLoading.value = true;

        if (currentDemoParam() === null && Object.keys(route.query).length === 0) {
            await reload();

            return;
        }

        try {
            await router.replace({ query: {} });
        } catch (err) {
            isLoading.value = false;
            error.value = extractErrorMessage(err, 'Не удалось открыть учебную заявку.');
        }
    }

    watch(
        () => demoQueryParam(route.query.demo),
        () => {
            reload();
        },
        { immediate: true },
    );

    onUnmounted(() => {
        disposed = true;
        pendingReload = false;
    });

    return {
        request,
        isLoading,
        error,
        demo,
        selectDemo,
        resetDemo,
        reload,
    };
}
