/**
 * Скачивание PDF счёта без перехода браузера на URL API.
 */
import api from '../../../shared/api/client';
import { extractErrorMessage } from '../../../shared/utils/errors';

const DEFAULT_DOWNLOAD_ERROR = 'Не удалось скачать счёт.';

/**
 * @param {string} downloadUrl
 * @returns {string}
 */
function apiPathFromDownloadUrl(downloadUrl) {
    if (typeof downloadUrl !== 'string' || downloadUrl === '') {
        throw new Error('Нет адреса скачивания счёта.');
    }

    return downloadUrl.startsWith('/api/')
        ? downloadUrl.slice('/api'.length)
        : downloadUrl;
}

/**
 * @param {unknown} value
 * @returns {value is Blob}
 */
function isBlob(value) {
    return typeof Blob !== 'undefined' && value instanceof Blob;
}

/**
 * @param {Blob} blob
 * @returns {Promise<object|null>}
 */
async function parseBlobJson(blob) {
    try {
        return JSON.parse(await blob.text());
    } catch {
        return null;
    }
}

/**
 * Сообщение об ошибке скачивания. При responseType=blob JSON 409 приходит как Blob.
 *
 * @param {unknown} err
 * @param {string} fallback
 * @returns {Promise<string>}
 */
export async function extractInvoiceDownloadError(err, fallback = DEFAULT_DOWNLOAD_ERROR) {
    const data = err?.response?.data;

    if (isBlob(data)) {
        const json = await parseBlobJson(data);

        if (json?.message && typeof json.message === 'string') {
            return json.message;
        }

        return fallback;
    }

    return extractErrorMessage(err, fallback);
}

/**
 * @param {unknown} header
 * @returns {string|null}
 */
function filenameFromDisposition(header) {
    if (typeof header !== 'string' || header === '') {
        return null;
    }

    const utfMatch = header.match(/filename\*=UTF-8''([^;]+)/i);

    if (utfMatch?.[1]) {
        try {
            return decodeURIComponent(utfMatch[1]);
        } catch {
            return utfMatch[1];
        }
    }

    const asciiMatch = header.match(/filename="?([^";]+)"?/i);

    return asciiMatch?.[1] ? asciiMatch[1].trim() : null;
}

/**
 * @param {Blob} blob
 * @param {string} filename
 */
function triggerBrowserDownload(blob, filename) {
    const objectUrl = URL.createObjectURL(blob);
    const link = document.createElement('a');

    link.href = objectUrl;
    link.download = filename;
    link.rel = 'noopener';
    document.body.appendChild(link);
    link.click();
    link.remove();

    window.setTimeout(() => {
        URL.revokeObjectURL(objectUrl);
    }, 1000);
}

/**
 * Скачивает PDF счёта. При 409 и других ошибках API бросает исключение axios.
 *
 * @param {string} downloadUrl
 * @param {string} fallbackFilename
 * @returns {Promise<void>}
 */
export async function downloadInvoiceFile(downloadUrl, fallbackFilename) {
    const response = await api.get(apiPathFromDownloadUrl(downloadUrl), {
        responseType: 'blob',
        headers: {
            Accept: 'application/pdf, application/json',
        },
    });

    const blob = response.data;
    const contentType = String(response.headers['content-type'] || blob?.type || '');

    if (!isBlob(blob) || contentType.includes('application/json')) {
        const json = isBlob(blob) ? await parseBlobJson(blob) : blob;
        const error = new Error(
            json?.message && typeof json.message === 'string'
                ? json.message
                : DEFAULT_DOWNLOAD_ERROR,
        );

        error.response = {
            status: response.status,
            data: json,
        };

        throw error;
    }

    const filename = filenameFromDisposition(response.headers['content-disposition'])
        || fallbackFilename
        || 'invoice-demo.pdf';

    triggerBrowserDownload(blob, filename);
}
