import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

declare global {
    interface Window {
        Pusher: typeof Pusher;
    }
}

let echo: Echo<'reverb'> | null = null;

/** One shared Reverb connection, opened only on pages that need live data. */
export const getEcho = () => (echo ??= createEcho());

/** A connection of its own, for a page that signs in to channels in another way. */
export function createEcho(options: { authEndpoint?: string; auth?: { headers: Record<string, string> } } = {}): Echo<'reverb'> | null {
    if (typeof window === 'undefined' || !import.meta.env.VITE_REVERB_APP_KEY) return null;

    window.Pusher = Pusher;
    const scheme = import.meta.env.VITE_REVERB_SCHEME ?? 'https';

    return new Echo({
        ...options,
        broadcaster: 'reverb',
        key: import.meta.env.VITE_REVERB_APP_KEY,
        wsHost: import.meta.env.VITE_REVERB_HOST,
        wsPort: Number(import.meta.env.VITE_REVERB_PORT ?? 80),
        wssPort: Number(import.meta.env.VITE_REVERB_PORT ?? 443),
        forceTLS: scheme === 'https',
        enabledTransports: ['ws', 'wss'],
    });
}
