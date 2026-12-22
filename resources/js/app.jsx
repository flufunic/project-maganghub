import React from 'react';
import '../css/app.css';
import '@fontsource/plus-jakarta-sans/400.css';
import '@fontsource/plus-jakarta-sans/500.css';
import '@fontsource/plus-jakarta-sans/600.css';
import '@fontsource/plus-jakarta-sans/700.css';
import '@fontsource/plus-jakarta-sans/800.css';
import './bootstrap';
import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { SidebarNotificationProvider } from './Components/SidebarNotificationContext';
import RrfSuaraGlobal from './Components/RrfSuaraGlobal'; // BARU

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,

    resolve: (name) =>
        resolvePageComponent(
            `./pages/${name}.jsx`,
            import.meta.glob('./pages/**/*.jsx'),
        ),

    setup({ el, App, props }) {
        createRoot(el).render(
            <SidebarNotificationProvider initialPage={props.initialPage}>
                <App {...props} />
                <RrfSuaraGlobal /> {/* BARU */}
            </SidebarNotificationProvider>,
        );
    },

    progress: {
        color: '#4B5563',
    },
});