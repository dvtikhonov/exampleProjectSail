/**
 * Форматирует количество позиции вместе с единицей измерения.
 *
 * @param {number|string} quantity
 * @param {string} unit
 * @returns {string}
 */
export function formatQuantity(quantity, unit) {
    return `${quantity} ${unit}`.trim();
}

/**
 * Подпись прогресса подбора: «9 из 10».
 *
 * @param {number} processedCount
 * @param {number} totalCount
 * @returns {string}
 */
export function formatMatchProgress(processedCount, totalCount) {
    return `${processedCount} из ${totalCount}`;
}
