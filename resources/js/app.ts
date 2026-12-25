import { createInertiaApp, router } from '@inertiajs/vue3';
import { i18nVue, loadLanguageAsync } from 'laravel-vue-i18n';
import { initializeTheme } from '@/composables/useAppearance';
import AdminLayout from '@/layouts/admin/Layout.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
import { shouldFlushPrefetch, shouldRefreshInbox } from '@/lib/prefetch';
import { registerServiceWorker } from '@/lib/registerServiceWorker';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'Welcome':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            case name.startsWith('admin/'):
                return [AppLayout, AdminLayout];
            default:
                return AppLayout;
        }
    },
    withApp: (app, { page }) => {
        // WCAG 3.1.1: keep <html lang> in step with the language on first load and after every switch.
        // Skipped during server-side rendering (Node has no document; the server writes <html lang> itself).
        if (typeof document !== 'undefined') {
            document.documentElement.lang = page.props.locale as string;
        }

        app.use(i18nVue, {
            lang: page.props.locale,
            fallbackLang: 'en',
            fallbackMissingTranslations: true,
            resolve: async (lang: string) => {
                const langs = import.meta.glob<{
                    default: Record<string, string>;
                }>('../../lang/*.json');

                return await langs[`../../lang/${lang}.json`]();
            },
        });

        // Switch language without a reload when the shared locale prop changes. A same-URL redirect
        // (saving the language on its own page) is a replace visit that fires no 'navigate' event,
        // so 'success' is listened to as well.
        const syncLocale = (locale: string) => {
            if (document.documentElement.lang === locale) {
                return;
            }

            document.documentElement.lang = locale;
            void loadLanguageAsync(locale);
        };

        router.on('navigate', (event) => {
            if (shouldFlushPrefetch(event.detail.page.component)) {
                router.flushAll();
            }
            syncLocale(event.detail.page.props.locale as string);

            // Back/Forward restores a saved page without asking the server: refresh just the bell count. The
            // reload is a visit, so it does not fire a 'history' navigation again.
            if (
                shouldRefreshInbox(
                    event.detail.page.component,
                    event.detail.type,
                )
            ) {
                router.reload({ only: ['inbox'] });
            }
        });
        router.on('success', (event) => {
            syncLocale(event.detail.page.props.locale as string);
        });

        // Links prefetch their pages (Doherty threshold). A save, edit or delete makes those copies stale, so the
        // prefetch cache is dropped after every non-GET visit.
        router.on('finish', (event) => {
            if (event.detail.visit.method !== 'get') {
                router.flushAll();
            }
        });

        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        // The theme's progress colour (navy in light, pale pink in dark, see app.css); Inertia writes it into a
        // <style> rule as is, so a CSS variable works. Navy is the fallback.
        color: 'var(--progress, #171717)',
        // Only visits slower than this show the bar, so fast (and prefetched) visits never flash it.
        delay: 250,
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();

// Installable PWA: register the service worker in production builds only...
if (import.meta.env.PROD) {
    registerServiceWorker();
}
