/**
 * Скачивание счёта со страницы заявки: blob вместо перехода по ссылке.
 */
import { ref, watch } from 'vue';
import { downloadInvoiceFile, extractInvoiceDownloadError } from '../api/invoiceApi';

/**
 * @param {import('vue').Ref<object>} invoice
 * @returns {{
 *   isDownloading: import('vue').Ref<boolean>,
 *   downloadError: import('vue').Ref<string|null>,
 *   download: () => Promise<void>,
 * }}
 */
export function useInvoiceDownload(invoice) {
    const isDownloading = ref(false);
    const downloadError = ref(null);

    watch(
        [
            () => invoice.value?.demo,
            () => invoice.value?.available,
            () => invoice.value?.downloadUrl,
        ],
        () => {
            downloadError.value = null;
        },
    );

    async function download() {
        const current = invoice.value;

        if (!current?.available || !current?.downloadUrl || isDownloading.value) {
            return;
        }

        isDownloading.value = true;
        downloadError.value = null;

        try {
            await downloadInvoiceFile(current.downloadUrl, current.filename);
        } catch (err) {
            downloadError.value = await extractInvoiceDownloadError(
                err,
                'Не удалось скачать счёт.',
            );
        } finally {
            isDownloading.value = false;
        }
    }

    return {
        isDownloading,
        downloadError,
        download,
    };
}
