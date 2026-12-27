/**
 * Достаёт понятное сообщение из ответа Laravel API
 * или из сетевой ошибки axios.
 *
 * @param {unknown} err
 * @param {string} fallback
 * @returns {string}
 */
export function extractErrorMessage(err, fallback = 'Не удалось загрузить данные. Попробуйте снова.') {
    const data = err?.response?.data;

    if (data?.message && typeof data.message === 'string') {
        return data.message;
    }

    if (data?.errors && typeof data.errors === 'object') {
        const firstField = Object.keys(data.errors)[0];
        const messages = data.errors[firstField];

        if (Array.isArray(messages) && messages.length > 0) {
            return String(messages[0]);
        }
    }

    if (isTimeoutError(err)) {
        return 'Превышено время ожидания ответа. Проверьте соединение и попробуйте снова.';
    }

    if (isNetworkError(err)) {
        return 'Нет связи с сервером. Проверьте соединение и попробуйте снова.';
    }

    if (typeof err?.message === 'string' && err.message !== '' && !err?.isAxiosError && !err?.response) {
        return err.message;
    }

    return fallback;
}

/**
 * @param {unknown} err
 * @returns {boolean}
 */
function isTimeoutError(err) {
    return err?.code === 'ECONNABORTED' || err?.code === 'ETIMEDOUT';
}

/**
 * @param {unknown} err
 * @returns {boolean}
 */
function isNetworkError(err) {
    if (err?.code === 'ERR_NETWORK') {
        return true;
    }

    return Boolean(err?.request) && !err?.response;
}
