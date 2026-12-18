import './bootstrap';
import { createApp, h, type DefineComponent } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';

const appName = 'Grupo TEM';

router.on('navigate', (event) => {
    const token = (event.detail.page.props as { csrf_token?: string }).csrf_token;
    if (token) {
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) {
            meta.setAttribute('content', token);
        }
    }
});

createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    resolve: async (name) => {
        const pages = import.meta.glob<DefineComponent>('./Pages/**/*.vue');
        const pageLoader = pages[`./Pages/${name}.vue`];
        if (!pageLoader) {
            throw new Error(`Inertia page not found: ./Pages/${name}.vue`);
        }
        return pageLoader();
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
    },
    progress: {
        color: '#4358dd',
    },
});
