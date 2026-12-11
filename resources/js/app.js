import '../css/app.css';
import './bootstrap';

import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from '@adonisjs/inertia/helpers';
import { createApp, h } from 'vue';
import { RoutePlugin, route } from './Support/route';
import { initPwaSupport } from './Support/usePwaInstall';

if (typeof window !== 'undefined') {
    window.route = route;
    initPwaSupport();

    // Tema gelap hanya untuk /admin; bersihkan class dark saat pindah ke halaman lain (RQC, Dashboard, Login).
    router.on('navigate', (event) => {
        const url = event.detail?.page?.url ?? window.location.pathname;
        if (!url.startsWith('/admin')) {
            document.documentElement.classList.remove('dark');
        }
    });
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
