// GAP (0.7.0) : abonnement de l'appareil aux notifications, depuis Réglages › Mobile et notifications.
(() => {
    const box = document.getElementById('gap-push');
    if (!box || box.dataset.ready) return;
    box.dataset.ready = '1';
    const state = document.getElementById('gap-push-state');
    const on = document.getElementById('gap-push-on');
    const off = document.getElementById('gap-push-off');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    const ios = /iPhone|iPad/.test(navigator.userAgent);

    const show = (text, mode) => {
        state.textContent = text;
        on.style.display = mode === 'on' ? '' : 'none';
        off.style.display = mode === 'off' ? '' : 'none';
    };
    const key = (base64) => {
        const pad = '='.repeat((4 - base64.length % 4) % 4);
        const raw = atob((base64 + pad).replace(/-/g, '+').replace(/_/g, '/'));
        return Uint8Array.from([...raw].map((c) => c.charCodeAt(0)));
    };
    const send = (method, body) => fetch(box.dataset.url, {
        method, credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify(body),
    }).then((r) => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); });

    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        show(ios && !standalone
            ? 'Sur iPhone, installez d\'abord GAP sur l\'écran d\'accueil (Partager › Sur l\'écran d\'accueil), puis ouvrez cet écran depuis l\'icône.'
            : 'Ce navigateur ne sait pas recevoir de notifications.', null);
        return;
    }

    const refresh = async () => {
        const reg = await navigator.serviceWorker.register('/sw.js');
        const sub = await reg.pushManager.getSubscription();
        if (Notification.permission === 'denied') {
            show('Notifications refusées pour GAP dans les réglages de l\'appareil : autorisez-les, puis rechargez cet écran.', null);
        } else if (sub) {
            show('Notifications actives sur cet appareil.', 'off');
            send('POST', sub.toJSON()).catch(() => {});
        } else {
            show('Notifications inactives sur cet appareil.', 'on');
        }
    };

    on.addEventListener('click', async () => {
        try {
            show('Activation…', null);
            if (await Notification.requestPermission() !== 'granted') return refresh();
            const reg = await navigator.serviceWorker.ready;
            const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key(box.dataset.key) });
            const json = sub.toJSON();
            json.contentEncoding = (PushManager.supportedContentEncodings || ['aes128gcm']).includes('aes128gcm') ? 'aes128gcm' : 'aesgcm';
            await send('POST', json);
            show('Notifications actives sur cet appareil. Rechargez la page pour le voir dans la liste.', 'off');
        } catch (e) {
            show('Activation impossible : ' + e.message, 'on');
        }
    });

    off.addEventListener('click', async () => {
        const reg = await navigator.serviceWorker.ready;
        const sub = await reg.pushManager.getSubscription();
        if (sub) {
            await send('DELETE', { endpoint: sub.endpoint }).catch(() => {});
            await sub.unsubscribe();
        }
        refresh();
    });

    refresh().catch((e) => show('Vérification impossible : ' + e.message, null));
})();
