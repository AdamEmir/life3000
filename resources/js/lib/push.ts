/**
 * Browser side of web push: what this browser can do, and the helpers to subscribe it and recognise it.
 */

export type PushSupport =
    | 'supported'
    | 'insecure'
    | 'ios-install'
    | 'unsupported';

export type SubscriptionPayload = {
    endpoint: string;
    keys: { p256dh: string; auth: string };
    content_encoding: 'aes128gcm' | 'aesgcm';
};

/** How long logout waits for the browser to drop its subscription. */
const FORGET_LIMIT_MS = 1500;

function isAppleTouchDevice(): boolean {
    return (
        /iPad|iPhone|iPod/.test(navigator.userAgent) ||
        // iPadOS reports itself as a Mac; a Mac has no touch points.
        (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)
    );
}

function isStandalone(): boolean {
    return (
        window.matchMedia('(display-mode: standalone)').matches ||
        (navigator as Navigator & { standalone?: boolean }).standalone === true
    );
}

/**
 * Whether this browser can get push notifications here: a secure context first, then iPhone / iPad outside the
 * installed app (Safari only allows push in a Home Screen web app), then the APIs themselves.
 */
export function pushSupport(): PushSupport {
    if (!window.isSecureContext) {
        return 'insecure';
    }

    if (isAppleTouchDevice() && !isStandalone()) {
        return 'ios-install';
    }

    if (
        !('serviceWorker' in navigator) ||
        !('PushManager' in window) ||
        !('Notification' in window)
    ) {
        return 'unsupported';
    }

    return 'supported';
}

/** Decode a base64url VAPID public key into the bytes pushManager.subscribe() expects. */
export function urlBase64ToUint8Array(key: string): Uint8Array<ArrayBuffer> {
    const padded = (key + '='.repeat((4 - (key.length % 4)) % 4))
        .replace(/-/g, '+')
        .replace(/_/g, '/');
    const raw = window.atob(padded);
    const bytes = new Uint8Array(raw.length);

    for (let i = 0; i < raw.length; i++) {
        bytes[i] = raw.charCodeAt(i);
    }

    return bytes;
}

/** sha256 of the text as lowercase hex (matches PHP's hash('sha256', ...)). */
export async function sha256Hex(text: string): Promise<string> {
    const digest = await crypto.subtle.digest(
        'SHA-256',
        new TextEncoder().encode(text),
    );

    return Array.from(new Uint8Array(digest), (byte) =>
        byte.toString(16).padStart(2, '0'),
    ).join('');
}

/**
 * The content encoding to ask the server for: aes128gcm (RFC 8291) unless the browser lists its encodings and
 * aes128gcm is not among them. A browser that does not list them (Safari) only speaks aes128gcm.
 */
function contentEncoding(): SubscriptionPayload['content_encoding'] {
    const supported = (
        window.PushManager as unknown as {
            supportedContentEncodings?: readonly string[];
        }
    ).supportedContentEncodings;

    return !supported || supported.includes('aes128gcm')
        ? 'aes128gcm'
        : 'aesgcm';
}

/** What PushDeviceController@store needs from a subscription. */
export function subscriptionPayload(
    sub: PushSubscription,
): SubscriptionPayload {
    const { keys } = sub.toJSON();

    return {
        endpoint: sub.endpoint,
        keys: { p256dh: keys?.p256dh ?? '', auth: keys?.auth ?? '' },
        content_encoding: contentEncoding(),
    };
}

/** This browser's push subscription, if it has a service worker and one. Never waits for a worker to install. */
export async function currentSubscription(): Promise<PushSubscription | null> {
    const registration = await navigator.serviceWorker?.getRegistration();

    return (await registration?.pushManager.getSubscription()) ?? null;
}

/**
 * On logout: drop this browser's push subscription so the next person on a shared phone gets nothing meant for the
 * previous account. Never fails and never takes longer than 1.5 s.
 */
export function forgetPushOnThisDevice(): Promise<void> {
    const forget = (async () => {
        try {
            await (await currentSubscription())?.unsubscribe();
        } catch {
            // Nothing to forget, or the browser refused; logout goes on either way.
        }
    })();
    const limit = new Promise<void>((resolve) =>
        window.setTimeout(resolve, FORGET_LIMIT_MS),
    );

    return Promise.race([forget, limit]);
}
