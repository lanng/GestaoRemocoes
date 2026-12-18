import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
window.axios.defaults.withCredentials = true;
window.axios.defaults.withXSRFToken = true;

// Only fall back to the meta tag when the live XSRF-TOKEN cookie is unavailable;
// never pin a static X-CSRF-TOKEN header that becomes stale after SPA login/session regeneration.
window.axios.interceptors.request.use((config) => {
    const hasXsrfCookie = document.cookie.split(';').some((c) => c.trim().startsWith('XSRF-TOKEN='));
    if (!hasXsrfCookie) {
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        if (token) {
            config.headers = config.headers ?? {};
            config.headers['X-CSRF-TOKEN'] = token;
        }
    }
    return config;
});
