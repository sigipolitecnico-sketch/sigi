import '../css/app.css';

import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';
import { initializeTheme } from './hooks/use-appearance';
import { sincronizarMetaCsrf } from './lib/sigi-fetch';

declare global {
    const route: typeof routeFn;
}

const appName = import.meta.env.VITE_APP_NAME || 'SIGI';

router.on('navigate', (event) => {
    const token = (event.detail.page.props as { csrf_token?: string | null })?.csrf_token;
    sincronizarMetaCsrf(token);
});

router.on('success', (event) => {
    const token = (event.detail.page.props as { csrf_token?: string | null })?.csrf_token;
    sincronizarMetaCsrf(token);
});

createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : `${appName} · Politécnico`),
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')),
    setup({ el, App, props }) {
        const tokenInicial = (props.initialPage.props as { csrf_token?: string | null })?.csrf_token;
        sincronizarMetaCsrf(tokenInicial);

        const root = createRoot(el);
        root.render(<App {...props} />);
    },
    progress: {
        color: '#8B1E1E',
    },
});

initializeTheme();
