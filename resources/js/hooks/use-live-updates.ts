import { getEcho } from '@/lib/echo';
import { type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

/**
 * Reloads the given props when something happens at a gate. Events are debounced,
 * so a rush of cars becomes a single request. Returns whether it is connected.
 */
export function useLiveUpdates(only: string[]): boolean {
    const orgId = usePage<SharedData>().props.auth.organisation?.id;
    const [live, setLive] = useState(false);
    const props = useRef(only);

    useEffect(() => {
        props.current = only;
    });

    useEffect(() => {
        const echo = getEcho();
        if (!echo || !orgId) return;

        let timer: number | undefined;
        const channel = echo.private(`organisation.${orgId}`);
        channel.listen('.lot.activity', () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(() => router.reload({ only: props.current }), 400);
        });
        channel.subscribed(() => setLive(true));
        channel.error(() => setLive(false));

        return () => {
            window.clearTimeout(timer);
            echo.leave(`organisation.${orgId}`);
        };
    }, [orgId]);

    return live;
}
