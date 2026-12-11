import '../css/app.css';
import './bootstrap';

import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from '@adonisjs/inertia/helpers';
import { createApp, h } from 'vue';
import { RoutePlugin, route } from './Support/route';
import { initPwaSupport } from './Support/usePwaInstall';

if (typeof window !== 'undefined') {
    window.route = route;
    initPwaSupport();
}

const appName = import.meta.env.VITE_APP_NAME || 'CTQ Audit Dashboard';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(RoutePlugin)
            .mount(el);
    },
    progress: {
        color: '#4B5563',
    },
});
