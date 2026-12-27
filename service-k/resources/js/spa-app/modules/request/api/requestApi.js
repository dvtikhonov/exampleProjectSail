/**
 * Публичное API текущей заявки. Вход не требуется.
 */
import api from '../../../shared/api/client';

const EMPTY_SNAPSHOT_ERROR = 'Сервер вернул пустой ответ заявки.';
const INCOMPLETE_SNAPSHOT_ERROR = 'Сервер вернул неполный ответ заявки.';

/**
 * Ключи-объекты, без которых страница заявки падает при отрисовке.
 *
 * @type {readonly string[]}
 */
const REQUIRED_OBJECT_KEYS = ['nextStep', 'payer', 'totals', 'invoice'];

/**
 * Ключи-массивы, без которых страница заявки падает при отрисовке.
 *
 * @type {readonly string[]}
 */
const REQUIRED_ARRAY_KEYS = ['timeline', 'lines', 'availablePresets'];

/**
 * @param {unknown} value
 * @returns {value is Record<string, unknown>}
 */
function isPlainObject(value) {
    return value !== null && typeof value === 'object' && !Array.isArray(value);
}

/**
 * Проверяет состав снимка заявки. Неполный ответ считается ошибкой загрузки.
 *
 * @param {unknown} snapshot
 * @returns {asserts snapshot is Record<string, unknown>}
 */
export function assertRequestSnapshot(snapshot) {
    if (!isPlainObject(snapshot)) {
        throw new Error(EMPTY_SNAPSHOT_ERROR);
    }

    const hasMissingObject = REQUIRED_OBJECT_KEYS.some((key) => !isPlainObject(snapshot[key]));
    const hasMissingArray = REQUIRED_ARRAY_KEYS.some((key) => !Array.isArray(snapshot[key]));
    const hasMissingBuyerActions = isPlainObject(snapshot.nextStep)
        && !Array.isArray(snapshot.nextStep.buyerActions);
    const hasInvalidBuyerAction = isPlainObject(snapshot.nextStep)
        && Array.isArray(snapshot.nextStep.buyerActions)
        && snapshot.nextStep.buyerActions.some((action) => (
            !isPlainObject(action)
            || typeof action.code !== 'string'
            || typeof action.label !== 'string'
        ));

    if (hasMissingObject || hasMissingArray || hasMissingBuyerActions || hasInvalidBuyerAction) {
        throw new Error(INCOMPLETE_SNAPSHOT_ERROR);
    }
}

/**
 * Снимок заявки: статусы, реквизиты, позиции, итог и мета счёта.
 *
 * @param {string|null|undefined} demo
 * @returns {Promise<object>}
 */
export async function fetchCurrentRequest(demo) {
    const params = {};

    if (typeof demo === 'string' && demo !== '') {
        params.demo = demo;
    }

    const { data } = await api.get('/requests/current', { params });
    const snapshot = data?.data;

    assertRequestSnapshot(snapshot);

    return snapshot;
}
