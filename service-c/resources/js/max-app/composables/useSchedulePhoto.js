/**
 * Фото графика: форма → readiness → OCR/match (poll до matched|failed|applied) → сводка/Issues → confirm apply.
 * «Сопоставить снова» пересчитывает сохранённые наблюдения без нового OCR. Запись графика — отдельное подтверждение.
 * Клиентский дедлайн не обрывает прогон: «Остановить» сохраняет id, «Продолжить опрос» читает тот же run.
 */
import { computed, onScopeDispose, ref, watch } from 'vue';
import { extractErrorMessage } from '../api';
import {
    applySchedulePhotoRun,
    checkSchedulePhotoReadiness,
    fetchSchedulePhotoCatalog,
    fetchSchedulePhotoConfig,
    fetchSchedulePhotoRestaurants,
    fetchSchedulePhotoRun,
    rematchSchedulePhotoRun,
    resolveSchedulePhotoDiscarded,
    startSchedulePhotoRun,
} from '../api/admin/schedulePhoto';

/** @typedef {import('../api/admin/schedulePhoto.js').SchedulePhotoReadiness} SchedulePhotoReadiness */
/** @typedef {import('../api/admin/schedulePhoto.js').SchedulePhotoRun} SchedulePhotoRun */
/** @typedef {import('../api/admin/schedulePhoto.js').SchedulePhotoMatchResult} SchedulePhotoMatchResult */
/** @typedef {import('../api/admin/schedulePhoto.js').SchedulePhotoBaseUrlOption} SchedulePhotoBaseUrlOption */

/** Fallback до ответа GET /config (PHP в Docker → host.docker.internal). */
const FALLBACK_BASE_URL = 'http://host.docker.internal:8083';
const OCR_POLL_INTERVAL_MS = 2000;
/** Опрос крутится, пока статус не один из этих. applying — фаза confirm, не OCR. */
const OCR_TERMINAL_STATUSES = new Set(['matched', 'failed', 'applied']);

/** Превью и файл формы: только эти MIME. Пустой и чужой type отсекаются до createObjectURL. */
const ALLOWED_PHOTO_MIME_TYPES = new Set(['image/jpeg', 'image/png', 'image/webp']);
const PHOTO_TYPE_ERROR = 'Допустимы только JPEG, PNG и WebP.';

/**
 * Зеркало PhotoTextScheduleWindow::END_OFFSET_DAYS (service-c).
 * Менять вместе с PHP SoT — иначе рассинхрон превью окна до ответа сервера.
 */
const SCHEDULE_WINDOW_END_OFFSET_DAYS = 6;

/**
 * @returns {string} YYYY-MM-DD (локальная дата)
 */
function todayIsoDate() {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');

    return `${y}-${m}-${d}`;
}

/**
 * @param {string} dateFrom
 * @returns {string}
 */
function dateToFrom(dateFrom) {
    const parts = dateFrom.split('-').map(Number);

    if (parts.length !== 3 || parts.some((n) => !Number.isFinite(n))) {
        return dateFrom;
    }

    const date = new Date(parts[0], parts[1] - 1, parts[2]);
    date.setDate(date.getDate() + SCHEDULE_WINDOW_END_OFFSET_DAYS);
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');

    return `${y}-${m}-${d}`;
}

/**
 * @param {string} dateFrom
 * @param {string} dateTo
 * @returns {string[]}
 */
function listDatesInWindow(dateFrom, dateTo) {
    const fromParts = dateFrom.split('-').map(Number);
    const toParts = dateTo.split('-').map(Number);

    if (
        fromParts.length !== 3
        || toParts.length !== 3
        || fromParts.some((n) => !Number.isFinite(n))
        || toParts.some((n) => !Number.isFinite(n))
    ) {
        return [];
    }

    /** @type {string[]} */
    const dates = [];
    const cursor = new Date(fromParts[0], fromParts[1] - 1, fromParts[2]);
    const end = new Date(toParts[0], toParts[1] - 1, toParts[2]);

    while (cursor <= end) {
        const y = cursor.getFullYear();
        const m = String(cursor.getMonth() + 1).padStart(2, '0');
        const d = String(cursor.getDate()).padStart(2, '0');
        dates.push(`${y}-${m}-${d}`);
        cursor.setDate(cursor.getDate() + 1);
    }

    return dates;
}

/**
 * @param {number} ms
 * @param {AbortSignal} [signal]
 * @returns {Promise<void>}
 */
function delay(ms, signal) {
    return new Promise((resolve, reject) => {
        if (signal?.aborted) {
            reject(pollAbortError());

            return;
        }

        /** @type {ReturnType<typeof setTimeout>|undefined} */
        let timer;

        const onAbort = () => {
            if (timer !== undefined) {
                clearTimeout(timer);
            }

            reject(pollAbortError());
        };

        timer = setTimeout(() => {
            signal?.removeEventListener('abort', onAbort);
            resolve();
        }, ms);

        signal?.addEventListener('abort', onAbort, { once: true });
    });
}

/**
 * @returns {DOMException}
 */
function pollAbortError() {
    return new DOMException('Опрос OCR прерван', 'AbortError');
}

/**
 * @param {unknown} value
 * @returns {string}
 */
function normalizeBaseUrl(value) {
    return String(value ?? '').trim().replace(/\/$/, '');
}

/**
 * Локальный Docker и loopback в тексте готовности не называются VPS.
 *
 * @param {string} url
 * @returns {boolean}
 */
function isLocalSchedulePhotoOrigin(url) {
    try {
        const host = new URL(url).hostname.toLowerCase();

        return host === 'host.docker.internal'
            || host === 'localhost'
            || host === '127.0.0.1';
    } catch {
        return false;
    }
}

/**
 * @param {unknown} list
 * @returns {{ id: number, name: string }[]}
 */
function normalizeNamedRows(list) {
    if (!Array.isArray(list)) {
        return [];
    }

    return list
        .filter((item) => item && Number(item.id) >= 1 && String(item.name || '').trim() !== '')
        .map((item) => ({
            id: Number(item.id),
            name: String(item.name).trim(),
        }));
}

/**
 * Отмена poll (уход со страницы) и axios CanceledError.
 *
 * @param {unknown} error
 * @returns {boolean}
 */
function isPollAborted(error) {
    if (!error || typeof error !== 'object') {
        return false;
    }

    const candidate = /** @type {{ name?: string, code?: string }} */ (error);

    return candidate.name === 'AbortError'
        || candidate.name === 'CanceledError'
        || candidate.code === 'ERR_CANCELED';
}

/**
 * @param {string|undefined|null} status
 * @returns {boolean}
 */
function isTerminalOcrStatus(status) {
    return OCR_TERMINAL_STATUSES.has(String(status ?? ''));
}

/**
 * @param {string|undefined|null} status
 * @returns {string}
 */
function progressForOcrStatus(status) {
    if (status === 'ocr_running') {
        return 'Распознавание фото (LLM)…';
    }

    if (status === 'pending') {
        return 'Ожидание очереди OCR…';
    }

    return `Статус: ${status || 'неизвестен'}`;
}

export function useSchedulePhoto() {
    const baseUrl = ref(FALLBACK_BASE_URL);
    /** @type {import('vue').Ref<SchedulePhotoBaseUrlOption[]>} */
    const baseUrlOptions = ref([
        { value: FALLBACK_BASE_URL, label: 'Локальный (host.docker.internal:8083)' },
    ]);
    const dateFrom = ref(todayIsoDate());
    /** @type {import('vue').Ref<string>} */
    const restaurantId = ref('');
    /** @type {import('vue').Ref<number[]>} */
    const selectedCategoryIds = ref([]);
    /** @type {import('vue').Ref<File|null>} */
    const photoFile = ref(null);
    /** @type {import('vue').Ref<string|null>} */
    const photoPreviewUrl = ref(null);
    const photoError = ref('');

    /** @type {import('vue').Ref<{ id: number, name: string }[]>} */
    const restaurants = ref([]);
    /** @type {import('vue').Ref<{ id: number, name: string }[]>} */
    const categories = ref([]);
    const catalogLoading = ref(false);
    const catalogError = ref('');
    const restaurantsLoading = ref(false);
    const categoriesLoading = ref(false);
    const categoriesError = ref('');
    let restaurantsRequestSeq = 0;
    let categoriesRequestSeq = 0;
    /** Поколение проверки готовности: ответ старого base_url не включает «Готовность OK». */
    let readinessRequestSeq = 0;
    /** Смена BASE_URL из GET /config не должна грузить рестораны дважды. */
    let skipBaseUrlRestaurantReload = 0;

    /** @type {import('vue').Ref<SchedulePhotoReadiness|null>} */
    const readiness = ref(null);
    const readinessLoading = ref(false);
    const readinessError = ref('');
    const readinessOk = ref(false);

    const running = ref(false);
    const runProgress = ref('');
    const runError = ref('');
    /** Опрос остановлен пользователем. id прогона на месте, это не ошибка OCR. */
    const pollPaused = ref(false);
    let disposed = false;
    /** @type {AbortController|null} */
    let pollAbortController = null;
    /** «Остановить»: прервать цикл, не затирая run. */
    let pollStopRequested = false;

    /** @type {import('vue').Ref<SchedulePhotoRun|null>} */
    const run = ref(null);

    const applying = ref(false);
    const applyError = ref('');
    const applied = ref(false);

    const resolvingDiscarded = ref(false);
    const resolveDiscardedError = ref('');
    const rematching = ref(false);
    const rematchError = ref('');
    /** @type {import('vue').Ref<Record<string, string>>} */
    const discardedResolveDishName = ref({});
    /** Ручной выбор дня, если OCR не вернул dates. Ключ — raw_title. */
    /** @type {import('vue').Ref<Record<string, string[]>>} */
    const discardedResolveDates = ref({});

    const restaurantOptions = computed(() => (
        [...restaurants.value].sort((a, b) => a.name.localeCompare(b.name, 'ru'))
    ));

    const restaurantSelectOptions = computed(() => [
        { value: '', label: 'Выберите ресторан', disabled: true },
        ...restaurantOptions.value.map((restaurant) => ({
            value: String(restaurant.id),
            label: restaurant.name,
        })),
    ]);

    const categoryOptions = computed(() => (
        [...categories.value].sort((a, b) => a.name.localeCompare(b.name, 'ru'))
    ));

    const selectedRestaurantName = computed(() => {
        const rid = restaurantId.value ? Number(restaurantId.value) : null;

        if (rid === null) {
            return '';
        }

        return restaurantOptions.value.find((r) => r.id === rid)?.name ?? '';
    });

    const selectedCategoryNames = computed(() => {
        const byId = new Map(categoryOptions.value.map((c) => [c.id, c.name]));

        return selectedCategoryIds.value
            .map((id) => ({ id, name: byId.get(id) ?? `id ${id}` }));
    });

    const windowDateFrom = computed(() => run.value?.date_from || dateFrom.value);

    const windowDateTo = computed(() => {
        if (run.value?.date_to) {
            return run.value.date_to;
        }

        return dateToFrom(dateFrom.value);
    });

    const matchResult = computed(() => run.value?.match_result ?? null);

    const matchedCount = computed(() => Number(matchResult.value?.matched_count ?? 0));

    const matchedItems = computed(() => matchResult.value?.matched ?? []);

    const issues = computed(() => matchResult.value?.issues ?? []);

    const discarded = computed(() => run.value?.discarded ?? []);

    const catalogScope = computed(() => (
        Array.isArray(run.value?.catalog_scope) ? run.value.catalog_scope : []
    ));

    /**
     * Текст сбоя каталога прогона. Пустая строка — scope собран, селектор блюд настоящий.
     */
    const runCatalogError = computed(() => {
        const message = run.value?.catalog_error;

        return typeof message === 'string' ? message.trim() : '';
    });

    /** Опции AppSearchSelect: имя + категория в description для локального поиска. */
    const catalogScopeSelectOptions = computed(() => (
        catalogScope.value.map((dish) => ({
            value: dish.name,
            label: dish.name,
            description: dish.category_name || undefined,
        }))
    ));

    const windowDates = computed(() => listDatesInWindow(
        windowDateFrom.value,
        windowDateTo.value,
    ));

    /** Matcher: нет в каталоге scope. */
    const issuesNotFound = computed(() => (
        issues.value.filter((issue) => issue.code === 'dish_not_found')
    ));

    /** Matcher: >1 кандидат в scope. */
    const issuesAmbiguous = computed(() => (
        issues.value.filter((issue) => issue.code === 'dish_ambiguous')
    ));

    /** Прочие коды matcher (напр. combo_unresolved). */
    const issuesOther = computed(() => (
        issues.value.filter((issue) => (
            issue.code !== 'dish_not_found'
            && issue.code !== 'dish_ambiguous'
        ))
    ));

    const hasUnresolvedRows = computed(() => (
        issues.value.length > 0 || discarded.value.length > 0
    ));

    const hasMatchResult = computed(() => (
        run.value !== null
        && (run.value.status === 'matched' || run.value.status === 'applying' || run.value.status === 'applied')
        && matchResult.value !== null
    ));

    /** matched_count = 0 → STOP, apply недоступен. */
    const isZeroMatchStop = computed(() => (
        hasMatchResult.value
        && matchedCount.value === 0
        && !applied.value
    ));

    /** Частичный матч: есть matched и есть issues/discarded. */
    const isPartialMatch = computed(() => (
        matchedCount.value > 0
        && hasUnresolvedRows.value
    ));

    /**
     * OCR ещё не в matched / failed / applied.
     * Новый «Запустить» не должен затирать id: повтор только через продолжение опроса.
     */
    const hasOpenOcrRun = computed(() => (
        run.value !== null
        && run.value.status !== 'applying'
        && !isTerminalOcrStatus(run.value.status)
    ));

    const canStart = computed(() => (
        readinessOk.value
        && !running.value
        && !pollPaused.value
        && !hasOpenOcrRun.value
        && !applying.value
        && !resolvingDiscarded.value
        && !rematching.value
        && !applied.value
        && baseUrl.value.trim() !== ''
        && dateFrom.value !== ''
        && restaurantId.value !== ''
        && selectedCategoryIds.value.length > 0
        && photoFile.value !== null
    ));

    const readinessOkMessage = computed(() => {
        const photoTextLabel = isLocalSchedulePhotoOrigin(baseUrl.value)
            ? 'локальный PhotoText'
            : 'VPS PhotoText';

        return `Готовность OK: AI, ${photoTextLabel} и sidecar доступны.`;
    });

    /** null — старый прогон: повторное сопоставление сервер ответит 409. */
    const hasSavedObservations = computed(() => Array.isArray(run.value?.observations));

    const canApply = computed(() => (
        hasMatchResult.value
        && !applied.value
        && !applying.value
        && !running.value
        && !resolvingDiscarded.value
        && !rematching.value
        && matchedCount.value > 0
        && run.value?.status === 'matched'
    ));

    /**
     * Повтор без OCR: только matched и только если строки фото сохранены.
     * Запись графика этой кнопкой не запускается.
     */
    const canRematch = computed(() => (
        run.value?.status === 'matched'
        && hasSavedObservations.value
        && !applied.value
        && !applying.value
        && !running.value
        && !resolvingDiscarded.value
        && !rematching.value
    ));

    const formLocked = computed(() => (
        running.value
        || pollPaused.value
        || hasOpenOcrRun.value
        || applying.value
        || resolvingDiscarded.value
        || rematching.value
        || applied.value
        || (run.value !== null && (
            run.value.status === 'matched'
            || run.value.status === 'applying'
            || run.value.status === 'pending'
            || run.value.status === 'ocr_running'
        ))
    ));

    /** Локальный POST или серверный захват applying: повторный confirm не уходит. */
    const scheduleApplying = computed(() => (
        applying.value || run.value?.status === 'applying'
    ));

    function revokePhotoPreview() {
        if (photoPreviewUrl.value) {
            URL.revokeObjectURL(photoPreviewUrl.value);
            photoPreviewUrl.value = null;
        }

        photoError.value = '';
    }

    /**
     * @param {string} mimeType
     * @returns {boolean}
     */
    function isAllowedSchedulePhotoMime(mimeType) {
        return ALLOWED_PHOTO_MIME_TYPES.has(mimeType);
    }

    /**
     * Чужой или пустой MIME не кладётся в форму и не декодируется через blob-URL.
     *
     * @param {File|null} file
     */
    function setPhotoFile(file) {
        revokePhotoPreview();

        if (file !== null && !isAllowedSchedulePhotoMime(file.type)) {
            photoFile.value = null;
            photoError.value = PHOTO_TYPE_ERROR;

            return;
        }

        photoFile.value = file;

        if (file) {
            photoPreviewUrl.value = URL.createObjectURL(file);
        }
    }

    function invalidateReadiness() {
        readinessRequestSeq += 1;
        readinessOk.value = false;
        readiness.value = null;
        readinessError.value = '';
        readinessLoading.value = false;
    }

    watch(baseUrl, () => {
        invalidateReadiness();

        if (skipBaseUrlRestaurantReload > 0) {
            skipBaseUrlRestaurantReload -= 1;

            return;
        }

        void refreshRestaurants();
    });

    watch(restaurantId, () => {
        selectedCategoryIds.value = [];
        void loadCategories();
    });

    function abortOcrPoll() {
        if (pollAbortController !== null) {
            pollAbortController.abort();
            pollAbortController = null;
        }
    }

    onScopeDispose(() => {
        disposed = true;
        abortOcrPoll();
        revokePhotoPreview();
    });

    const baseUrlSelectOptions = computed(() => (
        baseUrlOptions.value.map((option) => ({
            value: option.value,
            label: option.label,
        }))
    ));

    /**
     * @param {import('../api/admin/schedulePhoto.js').SchedulePhotoConfig|null|undefined} scheduleConfig
     */
    function applyScheduleConfig(scheduleConfig) {
        if (
            !scheduleConfig
            || !Array.isArray(scheduleConfig.allowed_base_urls)
            || scheduleConfig.allowed_base_urls.length === 0
        ) {
            return;
        }

        baseUrlOptions.value = scheduleConfig.allowed_base_urls
            .filter((option) => option && typeof option.value === 'string' && option.value.trim() !== '')
            .map((option) => ({
                value: normalizeBaseUrl(option.value),
                label: String(option.label || option.value),
            }));

        const allowedValues = new Set(baseUrlOptions.value.map((option) => option.value));
        const preferred = normalizeBaseUrl(scheduleConfig.default_base_url || '');
        let next = baseUrl.value;

        if (preferred !== '' && allowedValues.has(preferred)) {
            next = preferred;
        } else if (!allowedValues.has(baseUrl.value) && baseUrlOptions.value.length > 0) {
            next = baseUrlOptions.value[0].value;
        }

        if (next !== baseUrl.value) {
            skipBaseUrlRestaurantReload += 1;
            baseUrl.value = next;
        }
    }

    async function loadRestaurants() {
        const requestId = ++restaurantsRequestSeq;
        const url = normalizeBaseUrl(baseUrl.value);

        restaurantId.value = '';
        selectedCategoryIds.value = [];
        categories.value = [];
        categoriesError.value = '';
        restaurants.value = [];

        if (url === '') {
            restaurantsLoading.value = false;
            catalogError.value = 'Укажите BASE_URL.';

            return;
        }

        restaurantsLoading.value = true;
        catalogError.value = '';

        try {
            const list = await fetchSchedulePhotoRestaurants(url);

            if (requestId !== restaurantsRequestSeq || normalizeBaseUrl(baseUrl.value) !== url) {
                return;
            }

            restaurants.value = normalizeNamedRows(list);
        } catch (error) {
            if (requestId !== restaurantsRequestSeq) {
                return;
            }

            catalogError.value = extractErrorMessage(error);
            restaurants.value = [];
        } finally {
            if (requestId === restaurantsRequestSeq) {
                restaurantsLoading.value = false;
            }
        }
    }

    async function refreshRestaurants() {
        await loadRestaurants();
    }

    async function loadCategories() {
        const requestId = ++categoriesRequestSeq;
        const url = normalizeBaseUrl(baseUrl.value);
        const rid = restaurantId.value ? Number(restaurantId.value) : 0;

        categories.value = [];
        categoriesError.value = '';

        if (url === '' || !Number.isInteger(rid) || rid < 1) {
            categoriesLoading.value = false;

            return;
        }

        categoriesLoading.value = true;

        try {
            const catalog = await fetchSchedulePhotoCatalog(url, rid);

            if (
                requestId !== categoriesRequestSeq
                || normalizeBaseUrl(baseUrl.value) !== url
                || Number(restaurantId.value) !== rid
            ) {
                return;
            }

            categories.value = normalizeNamedRows(catalog?.categories);
        } catch (error) {
            if (requestId !== categoriesRequestSeq) {
                return;
            }

            categoriesError.value = extractErrorMessage(error);
            categories.value = [];
        } finally {
            if (requestId === categoriesRequestSeq) {
                categoriesLoading.value = false;
            }
        }
    }

    function reloadCategories() {
        void loadCategories();
    }

    async function loadCatalog() {
        catalogLoading.value = true;
        catalogError.value = '';

        /** @type {string} */
        let configError = '';

        try {
            const scheduleConfig = await fetchSchedulePhotoConfig();
            applyScheduleConfig(scheduleConfig);
        } catch (error) {
            configError = extractErrorMessage(error);
        } finally {
            catalogLoading.value = false;
        }

        await loadRestaurants();

        if (configError !== '') {
            catalogError.value = catalogError.value !== ''
                ? `${configError} ${catalogError.value}`
                : configError;
        }
    }

    /**
     * @param {string} value
     */
    function setBaseUrl(value) {
        baseUrl.value = normalizeBaseUrl(value);
    }

    /**
     * @param {string} value
     */
    function setDateFrom(value) {
        dateFrom.value = value;
    }

    /**
     * @param {string} value
     */
    function setRestaurantId(value) {
        restaurantId.value = value;
    }

    /**
     * @param {number} categoryId
     * @param {boolean} checked
     */
    function setCategoryChecked(categoryId, checked) {
        const current = new Set(selectedCategoryIds.value);

        if (checked) {
            current.add(categoryId);
        } else {
            current.delete(categoryId);
        }

        selectedCategoryIds.value = [...current].sort((a, b) => a - b);
    }

    /**
     * @param {boolean} checked
     */
    function setAllCategoriesChecked(checked) {
        if (!checked) {
            selectedCategoryIds.value = [];

            return;
        }

        selectedCategoryIds.value = categoryOptions.value.map((c) => c.id);
    }

    async function checkReadiness() {
        if (readinessLoading.value || running.value || applying.value) {
            return;
        }

        const requestId = ++readinessRequestSeq;
        const url = normalizeBaseUrl(baseUrl.value);

        if (url === '') {
            readinessError.value = 'Укажите BASE_URL.';
            readinessOk.value = false;

            return;
        }

        readinessLoading.value = true;
        readinessError.value = '';
        readiness.value = null;
        readinessOk.value = false;

        try {
            const result = await checkSchedulePhotoReadiness(url);

            if (requestId !== readinessRequestSeq || normalizeBaseUrl(baseUrl.value) !== url) {
                return;
            }

            readiness.value = result;
            readinessOk.value = result.ok === true;

            if (!result.ok) {
                readinessError.value = buildReadinessFailureMessage(result);
            }
        } catch (error) {
            if (requestId !== readinessRequestSeq || normalizeBaseUrl(baseUrl.value) !== url) {
                return;
            }

            readinessOk.value = false;
            readiness.value = null;
            readinessError.value = extractErrorMessage(error);
        } finally {
            if (requestId === readinessRequestSeq) {
                readinessLoading.value = false;
            }
        }
    }

    /**
     * @param {SchedulePhotoReadiness} result
     * @returns {string}
     */
    function buildReadinessFailureMessage(result) {
        /** @type {string[]} */
        const parts = [];

        if (!result.ai_access?.ok) {
            parts.push(result.ai_access?.message || 'Нет доступа AI');
        }

        if (!result.phototext?.ok) {
            const fallback = isLocalSchedulePhotoOrigin(baseUrl.value)
                ? 'Локальный PhotoText недоступен'
                : 'VPS PhotoText недоступен';
            parts.push(result.phototext?.message || fallback);
        }

        if (!result.sidecar?.ok) {
            parts.push(result.sidecar?.message || 'Sidecar LLM не запущен');
        }

        return parts.join(' · ') || 'Проверка готовности не пройдена.';
    }

    /**
     * @param {SchedulePhotoRun} finished
     */
    function acceptFinishedRun(finished) {
        run.value = finished;
        pollPaused.value = false;

        if (finished.status === 'failed') {
            throw new Error(finished.error_message || 'OCR/match не удалось.');
        }

        if (finished.status === 'applied') {
            applied.value = true;
            runProgress.value = '';

            return;
        }

        if (finished.status !== 'matched') {
            throw new Error(`Неожиданный статус прогона: ${finished.status}`);
        }

        runProgress.value = '';
    }

    /** Остановка опроса без ошибки и без сброса id. */
    function pauseOcrPollKeepingRun() {
        pollPaused.value = true;
        runError.value = '';
        runProgress.value = '';
    }

    async function startRun() {
        if (!canStart.value || photoFile.value === null) {
            return;
        }

        running.value = true;
        pollPaused.value = false;
        pollStopRequested = false;
        runError.value = '';
        applyError.value = '';
        applied.value = false;
        run.value = null;
        runProgress.value = 'Запуск OCR…';

        try {
            const created = await startSchedulePhotoRun({
                baseUrl: baseUrl.value.trim(),
                dateFrom: dateFrom.value,
                restaurantId: Number(restaurantId.value),
                categoryIds: [...selectedCategoryIds.value],
                photo: photoFile.value,
            });

            if (disposed) {
                return;
            }

            run.value = created;

            if (isTerminalOcrStatus(created.status)) {
                acceptFinishedRun(created);

                return;
            }

            if (pollStopRequested) {
                pauseOcrPollKeepingRun();

                return;
            }

            runProgress.value = progressForOcrStatus(created.status);
            await pollRunUntilTerminal(created.id);
        } catch (error) {
            if (disposed || isPollAborted(error)) {
                return;
            }

            runError.value = extractErrorMessage(error);
            runProgress.value = '';
        } finally {
            running.value = false;
            pollStopRequested = false;
        }
    }

    /**
     * Крутит GET прогона, пока статус не matched / failed / applied.
     * «Остановить» прерывает цикл и оставляет id.
     *
     * @param {string} runId
     */
    async function pollRunUntilTerminal(runId) {
        running.value = true;
        pollPaused.value = false;

        try {
            const finished = await waitForRunCompletion(runId);
            acceptFinishedRun(finished);
        } catch (error) {
            if (disposed || isPollAborted(error)) {
                if (!disposed && pollStopRequested && !isTerminalOcrStatus(run.value?.status)) {
                    pauseOcrPollKeepingRun();
                }

                return;
            }

            runError.value = extractErrorMessage(error);
            runProgress.value = '';
        } finally {
            running.value = false;
            pollStopRequested = false;
        }
    }

    /**
     * @param {string} runId
     * @returns {Promise<SchedulePhotoRun>}
     */
    async function waitForRunCompletion(runId) {
        const controller = new AbortController();
        pollAbortController = controller;

        if (disposed) {
            controller.abort();
        }

        try {
            while (!disposed && !controller.signal.aborted) {
                const current = await fetchSchedulePhotoRun(runId, {
                    signal: controller.signal,
                });

                if (disposed) {
                    throw pollAbortError();
                }

                run.value = current;

                if (isTerminalOcrStatus(current.status)) {
                    return current;
                }

                if (controller.signal.aborted) {
                    throw pollAbortError();
                }

                runProgress.value = progressForOcrStatus(current.status);
                await delay(OCR_POLL_INTERVAL_MS, controller.signal);
            }
        } finally {
            if (pollAbortController === controller) {
                pollAbortController = null;
            }
        }

        throw pollAbortError();
    }

    /** Прервать опрос. Прогон на сервере и ссылка `run.id` остаются. */
    function stopOcrPoll() {
        if (!running.value) {
            return;
        }

        pollStopRequested = true;
        abortOcrPoll();
    }

    /** Снова читать тот же прогон, пока статус не терминальный. */
    async function resumeOcrPoll() {
        const current = run.value;

        if (
            current === null
            || running.value
            || applying.value
            || resolvingDiscarded.value
            || rematching.value
            || isTerminalOcrStatus(current.status)
        ) {
            return;
        }

        pollStopRequested = false;
        runError.value = '';
        applyError.value = '';
        runProgress.value = progressForOcrStatus(current.status);
        await pollRunUntilTerminal(current.id);
    }

    async function confirmApply() {
        if (!canApply.value || !run.value) {
            return;
        }

        applying.value = true;
        applyError.value = '';

        try {
            const result = await applySchedulePhotoRun(run.value.id);
            run.value = result;
            applied.value = result.status === 'applied'
                || result.match_result?.applied === true;
        } catch (error) {
            applyError.value = extractErrorMessage(error);
            if (run.value?.id) {
                try {
                    const current = await fetchSchedulePhotoRun(run.value.id);
                    run.value = current;
                    applied.value = current.status === 'applied'
                        || current.match_result?.applied === true;
                } catch {
                    // Исходная ошибка apply уже показана; refresh упал — статус на экране может врать.
                    const refreshWarning = 'Не удалось обновить статус.';
                    applyError.value = applyError.value
                        ? `${applyError.value} ${refreshWarning}`
                        : refreshWarning;
                }
            }
        } finally {
            applying.value = false;
        }
    }

    function cancelMatch() {
        if (scheduleApplying.value || running.value || resolvingDiscarded.value || rematching.value) {
            return;
        }

        pollStopRequested = false;
        pollPaused.value = false;
        run.value = null;
        runError.value = '';
        applyError.value = '';
        applied.value = false;
        runProgress.value = '';
        resolveDiscardedError.value = '';
        rematchError.value = '';
        discardedResolveDishName.value = {};
        discardedResolveDates.value = {};
    }

    /**
     * Ответ resolve/rematch — прогон со снимком match.
     * Чужой JSON (например страница меню) не подменяет экран.
     *
     * @param {unknown} value
     * @returns {value is SchedulePhotoRun}
     */
    function isSchedulePhotoRunPayload(value) {
        if (value === null || typeof value !== 'object') {
            return false;
        }

        const runPayload = /** @type {SchedulePhotoRun} */ (value);

        return typeof runPayload.id === 'string'
            && runPayload.id !== ''
            && typeof runPayload.status === 'string'
            && runPayload.match_result !== null
            && typeof runPayload.match_result === 'object';
    }

    /**
     * Снимок прогона с сервера — источник discarded и matched.
     * Черновики выбора блюда/дня остаются только у строк, которые всё ещё отброшены.
     *
     * @param {SchedulePhotoRun} next
     */
    function replaceRunFromServer(next) {
        run.value = next;

        const stillDiscarded = new Set(
            (Array.isArray(next?.discarded) ? next.discarded : [])
                .map((row) => row?.raw_title)
                .filter((title) => typeof title === 'string' && title !== ''),
        );

        /** @type {Record<string, string>} */
        const nextDishes = {};
        for (const [title, dishName] of Object.entries(discardedResolveDishName.value)) {
            if (stillDiscarded.has(title)) {
                nextDishes[title] = dishName;
            }
        }
        discardedResolveDishName.value = nextDishes;

        /** @type {Record<string, string[]>} */
        const nextDates = {};
        for (const [title, dates] of Object.entries(discardedResolveDates.value)) {
            if (stillDiscarded.has(title)) {
                nextDates[title] = dates;
            }
        }
        discardedResolveDates.value = nextDates;
    }

    /**
     * @param {string} rawTitle
     * @param {string} dishName
     */
    function setDiscardedResolveDishName(rawTitle, dishName) {
        discardedResolveDishName.value = {
            ...discardedResolveDishName.value,
            [rawTitle]: dishName,
        };
    }

    /**
     * @param {import('../api/admin/schedulePhoto.js').SchedulePhotoDiscarded} row
     * @returns {string}
     */
    function aliasHintLine(row) {
        if (row.split_note) {
            return row.split_note;
        }

        if (runCatalogError.value !== '') {
            if (row.suggested_canon) {
                return `В словаре: ${row.suggested_canon}`;
            }

            return '';
        }

        if (row.suggested_canon && row.suggested_in_scope) {
            return `По алиасу: ${row.suggested_canon}`;
        }

        if (row.suggested_canon && !row.suggested_in_scope) {
            return `В словаре: ${row.suggested_canon} — нет в выбранных категориях`;
        }

        return 'Алиаса нет — выберите блюдо из каталога; пара OCR→канон сохранится в словарь';
    }

    /**
     * @param {import('../api/admin/schedulePhoto.js').SchedulePhotoDiscarded} row
     * @returns {string}
     */
    function aliasMarkdownSnippet(row) {
        const dish = discardedResolveDishName.value[row.raw_title]
            || row.suggested_canon
            || 'Канон из каталога';
        const ocrTitle = row.alias_title || row.raw_title;

        return `| ${ocrTitle} | ${dish} |`;
    }

    /**
     * Дни с фото внутри окна. Пустой список — OCR даты не сохранил.
     *
     * @param {import('../api/admin/schedulePhoto.js').SchedulePhotoDiscarded} row
     * @returns {string[]}
     */
    function datesOnPhoto(row) {
        const from = windowDateFrom.value;
        const to = windowDateTo.value;

        if (!Array.isArray(row?.dates)) {
            return [];
        }

        return [...new Set(row.dates.filter((date) => (
            typeof date === 'string' && date >= from && date <= to
        )))].sort();
    }

    /**
     * В график идут только дни с фото. Если их нет — отмеченные вручную, не всё окно.
     *
     * @param {import('../api/admin/schedulePhoto.js').SchedulePhotoDiscarded} row
     * @returns {string[]}
     */
    function datesForResolve(row) {
        const photoDates = datesOnPhoto(row);

        if (photoDates.length > 0) {
            return photoDates;
        }

        return discardedResolveDates.value[row.raw_title] ?? [];
    }

    /**
     * @param {string} rawTitle
     * @param {string} date
     * @returns {boolean}
     */
    function isDiscardedDateSelected(rawTitle, date) {
        return (discardedResolveDates.value[rawTitle] ?? []).includes(date);
    }

    /**
     * @param {string} rawTitle
     * @param {string} date
     * @param {boolean} checked
     */
    function toggleDiscardedResolveDate(rawTitle, date, checked) {
        const current = discardedResolveDates.value[rawTitle] ?? [];
        const next = checked
            ? [...new Set([...current, date])].sort()
            : current.filter((item) => item !== date);

        discardedResolveDates.value = {
            ...discardedResolveDates.value,
            [rawTitle]: next,
        };
    }

    /**
     * @param {string} iso
     * @returns {string}
     */
    function formatDateChip(iso) {
        const parts = iso.split('-').map(Number);

        if (parts.length !== 3 || parts.some((n) => !Number.isFinite(n))) {
            return iso;
        }

        const weekdays = ['вс', 'пн', 'вт', 'ср', 'чт', 'пт', 'сб'];
        const date = new Date(parts[0], parts[1] - 1, parts[2]);
        const day = String(parts[2]).padStart(2, '0');
        const month = String(parts[1]).padStart(2, '0');

        return `${day}.${month} ${weekdays[date.getDay()] ?? ''}`;
    }

    /**
     * @param {import('../api/admin/schedulePhoto.js').SchedulePhotoDiscarded} row
     */
    async function resolveDiscardedRow(row) {
        if (!run.value || applied.value || applying.value || resolvingDiscarded.value || rematching.value) {
            return;
        }

        if (run.value.status !== 'matched') {
            return;
        }

        if (row.split_note && !row.alias_title) {
            resolveDiscardedError.value = row.split_note;

            return;
        }

        if (runCatalogError.value !== '') {
            resolveDiscardedError.value = runCatalogError.value;

            return;
        }

        const dates = datesForResolve(row);

        if (dates.length === 0) {
            resolveDiscardedError.value = 'Отметьте день с фото. В график не попадают все дни окна.';

            return;
        }

        const dishName = row.suggested_in_scope && row.suggested_canon
            ? row.suggested_canon
            : (discardedResolveDishName.value[row.raw_title] || '').trim();

        if (!row.suggested_in_scope && dishName === '') {
            resolveDiscardedError.value = `Выберите блюдо для «${row.raw_title}».`;

            return;
        }

        resolvingDiscarded.value = true;
        resolveDiscardedError.value = '';

        try {
            const result = await resolveSchedulePhotoDiscarded(run.value.id, {
                rawTitle: row.raw_title,
                dates,
                dishName: row.suggested_in_scope ? null : dishName,
            });

            if (!isSchedulePhotoRunPayload(result)) {
                resolveDiscardedError.value = 'Список алиасов не обновился. Результат сопоставления оставлен на экране.';

                return;
            }

            const aliasPersistError = typeof result.alias_persist_error === 'string'
                ? result.alias_persist_error.trim()
                : '';
            replaceRunFromServer(result);
            rematchError.value = '';

            // Soft-fail словаря: строка уже resolved, показываем warning без отката.
            if (aliasPersistError !== '') {
                resolveDiscardedError.value = aliasPersistError;
            }
        } catch (error) {
            resolveDiscardedError.value = extractErrorMessage(error);
        } finally {
            resolvingDiscarded.value = false;
        }
    }

    /**
     * Повторное сопоставление сохранённых наблюдений. Sidecar и apply не вызываются.
     */
    async function rematchRun() {
        if (!canRematch.value || !run.value) {
            return;
        }

        rematching.value = true;
        rematchError.value = '';
        resolveDiscardedError.value = '';

        try {
            const result = await rematchSchedulePhotoRun(run.value.id);
            replaceRunFromServer(result);
            applied.value = false;
        } catch (error) {
            rematchError.value = extractErrorMessage(error);
            if (run.value?.id) {
                try {
                    replaceRunFromServer(await fetchSchedulePhotoRun(run.value.id));
                } catch {
                    const refreshWarning = 'Не удалось обновить прогон.';
                    rematchError.value = rematchError.value
                        ? `${rematchError.value} ${refreshWarning}`
                        : refreshWarning;
                }
            }
        } finally {
            rematching.value = false;
        }
    }

    function resetForNewRun() {
        if (running.value || applying.value || resolvingDiscarded.value || rematching.value) {
            return;
        }

        cancelMatch();
        setPhotoFile(null);
        photoError.value = '';
        invalidateReadiness();
    }

    /**
     * @param {string} code
     * @returns {string}
     */
    function issueCodeLabel(code) {
        if (code === 'dish_not_found') {
            return 'Не найдено в каталоге';
        }

        if (code === 'dish_ambiguous') {
            return 'Неоднозначно (>1 кандидат)';
        }

        if (code === 'combo_unresolved') {
            return 'Комбо не разобрано';
        }

        return code || 'Проблема';
    }

    /**
     * Подпись причины отброшенной OCR-строки (не ушла в match).
     *
     * @param {string} reason
     * @returns {string}
     */
    function discardedReasonLabel(reason) {
        if (reason === 'dish_not_found') {
            return 'Нет однозначного канона в scope (0 кандидатов)';
        }

        if (reason === 'dish_ambiguous') {
            return 'Несколько кандидатов в scope — не угадываем';
        }

        if (reason === 'out_of_window') {
            return 'Дата вне окна 7 дней';
        }

        if (reason === 'unspecified' || !reason) {
            return 'Отброшено OCR без однозначного канона';
        }

        return reason;
    }

    /**
     * @param {string[]} dates
     * @returns {string}
     */
    function formatDatesList(dates) {
        if (!Array.isArray(dates) || dates.length === 0) {
            return '—';
        }

        return dates.join(', ');
    }

    return {
        baseUrl,
        baseUrlSelectOptions,
        dateFrom,
        restaurantId,
        selectedCategoryIds,
        photoFile,
        photoPreviewUrl,
        photoError,
        restaurants,
        categories,
        catalogLoading,
        catalogError,
        restaurantsLoading,
        categoriesLoading,
        categoriesError,
        readinessOkMessage,
        readiness,
        readinessLoading,
        readinessError,
        readinessOk,
        running,
        runProgress,
        runError,
        pollPaused,
        hasOpenOcrRun,
        run,
        applying,
        scheduleApplying,
        applyError,
        applied,
        restaurantSelectOptions,
        categoryOptions,
        selectedRestaurantName,
        selectedCategoryNames,
        windowDateFrom,
        windowDateTo,
        matchResult,
        matchedCount,
        matchedItems,
        issues,
        issuesNotFound,
        issuesAmbiguous,
        issuesOther,
        discarded,
        catalogScope,
        runCatalogError,
        catalogScopeSelectOptions,
        windowDates,
        datesOnPhoto,
        datesForResolve,
        isDiscardedDateSelected,
        toggleDiscardedResolveDate,
        formatDateChip,
        resolvingDiscarded,
        resolveDiscardedError,
        discardedResolveDishName,
        rematching,
        rematchError,
        hasSavedObservations,
        hasUnresolvedRows,
        hasMatchResult,
        isZeroMatchStop,
        isPartialMatch,
        canStart,
        canApply,
        canRematch,
        formLocked,
        loadCatalog,
        reloadCategories,
        setBaseUrl,
        setDateFrom,
        setRestaurantId,
        setCategoryChecked,
        setAllCategoriesChecked,
        setPhotoFile,
        checkReadiness,
        startRun,
        stopOcrPoll,
        resumeOcrPoll,
        confirmApply,
        rematchRun,
        cancelMatch,
        resetForNewRun,
        setDiscardedResolveDishName,
        aliasHintLine,
        aliasMarkdownSnippet,
        resolveDiscardedRow,
        issueCodeLabel,
        discardedReasonLabel,
        formatDatesList,
    };
}
