/**
 * Axios-клиент публичного API service-k.
 *
 * CSRF берётся из meta-тега Blade. Cookie сессии не требуются:
 * кабинет открывается без входа.
 * timeout ограничивает ожидание ответа, чтобы спиннер не крутился бесконечно.
 */
import axios from 'axios';

const api = axios.create({
    baseURL: '/api',
    timeout: 10000,
    headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    },
});

api.interceptors.request.use((config) => {
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    if (token) {
        config.headers['X-CSRF-TOKEN'] = token;
    }

    return config;
});

export default api;
