// GAP (0.7.0) : enregistre le service worker (application installable, notifications).
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}
