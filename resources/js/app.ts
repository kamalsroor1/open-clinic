import { createInertiaApp } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

void createInertiaApp({
    title: (title) => (title ? `${title} · العيادة` : 'العيادة'),
    layout: (name) => (name.startsWith('auth/') ? AuthLayout : AppLayout),
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#0f766e',
    },
});

initializeFlashToast();
