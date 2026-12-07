const SERVICE_WORKER_URL = '/sw.js';

function webPushConfig() {
    return window.__nerdikWebPushConfig ?? null;
}

function vapidPublicKey() {
    const config = webPushConfig();

    return config?.public_key || import.meta.env.VITE_VAPID_PUBLIC_KEY || '';
}

function urlBase64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const rawData = window.atob(base64);
    const outputArray = new Uint8Array(rawData.length);

    for (let i = 0; i < rawData.length; ++i) {
        outputArray[i] = rawData.charCodeAt(i);
    }

    return outputArray;
}

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

async function registerServiceWorker() {
    if (! ('serviceWorker' in navigator)) {
        throw new Error('unsupported');
    }

    return navigator.serviceWorker.register(SERVICE_WORKER_URL, { scope: '/' });
}

export async function getLocalPushSubscription() {
    if (! ('serviceWorker' in navigator) || ! ('PushManager' in window)) {
        return null;
    }

    const registration = await navigator.serviceWorker.getRegistration(SERVICE_WORKER_URL);

    if (! registration) {
        return null;
    }

    return registration.pushManager.getSubscription();
}

export async function enableWebPush() {
    const config = webPushConfig();
    const publicKey = vapidPublicKey();

    if (! config || ! publicKey) {
        throw new Error('not_configured');
    }

    if (! ('Notification' in window) || ! ('serviceWorker' in navigator) || ! ('PushManager' in window)) {
        throw new Error('unsupported');
    }

    const permission = await Notification.requestPermission();

    if (permission !== 'granted') {
        throw new Error('denied');
    }

    const registration = await registerServiceWorker();
    let subscription = await registration.pushManager.getSubscription();

    if (! subscription) {
        subscription = await registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: urlBase64ToUint8Array(publicKey),
        });
    }

    const json = subscription.toJSON();

    await fetch(config.store_url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
        },
        credentials: 'same-origin',
        body: JSON.stringify({
            endpoint: json.endpoint,
            public_key: json.keys?.p256dh ?? null,
            auth_token: json.keys?.auth ?? null,
            content_encoding: 'aes128gcm',
        }),
    }).then((response) => {
        if (! response.ok) {
            throw new Error('store_failed');
        }
    });

    return subscription;
}

export async function disableWebPush() {
    const config = webPushConfig();
    const subscription = await getLocalPushSubscription();

    if (! subscription) {
        return;
    }

    const endpoint = subscription.endpoint;

    if (config?.destroy_url) {
        await fetch(config.destroy_url, {
            method: 'DELETE',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
            },
            credentials: 'same-origin',
            body: JSON.stringify({ endpoint }),
        }).catch(() => undefined);
    }

    await subscription.unsubscribe();
}

export function bootWebPushApi() {
    window.__nerdikWebPush = {
        enable: enableWebPush,
        disable: disableWebPush,
        getSubscription: getLocalPushSubscription,
        isSupported: () => 'Notification' in window && 'serviceWorker' in navigator && 'PushManager' in window,
    };
}