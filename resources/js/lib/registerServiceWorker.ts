/**
 * Registers the Life3000 service worker (public/sw.js) once the page has loaded.
 * Does nothing in browsers without service worker support.
 */
export function registerServiceWorker(): void {
    if (!('serviceWorker' in navigator)) {
        return;
    }

    window.addEventListener('load', () => {
        void navigator.serviceWorker.register('/sw.js', { scope: '/' });
    });
}
