import { ParkingMark } from '@/components/parking-mark';
import { useEffect, useState } from 'react';

const SEEN = 'gate-splash-seen';

/** The little car that drives along the bar while something loads. */
export function CarLoader({ label }: { label: string }) {
    return (
        <div role="status" className="flex w-56 flex-col items-center gap-3">
            <div aria-hidden="true" className="relative h-7 w-full overflow-hidden">
                <svg viewBox="0 0 34 18" className="pt-drive absolute top-0.5 left-0 h-[18px] w-[34px]">
                    <path d="M2 12 L5 6 Q7 3 11 3 L21 3 Q24 3 26 5 L29 8 L31 9 Q33 10 33 12 L33 14 L2 14 Z" fill="var(--brand-mango)" />
                    <circle cx="9" cy="14" r="3" fill="currentColor" />
                    <circle cx="26" cy="14" r="3" fill="currentColor" />
                </svg>
                <span className="absolute inset-x-0 bottom-0.5 h-1 rounded-full bg-current opacity-20" />
            </div>
            <span className="text-sm font-semibold opacity-80">{label}</span>
        </div>
    );
}

/** Shown once per browser session when the gate opens: the logo, then it fades away. It never blocks a tap for long. */
export function GateSplash() {
    const [state, setState] = useState<'show' | 'leaving' | 'gone'>(() => (sessionStorage.getItem(SEEN) ? 'gone' : 'show'));

    useEffect(() => {
        if (state !== 'show') return;
        sessionStorage.setItem(SEEN, '1');
        const leave = setTimeout(() => setState('leaving'), 1100);
        return () => clearTimeout(leave);
    }, [state]);

    if (state === 'gone') return null;

    return (
        <div
            aria-hidden="true"
            onClick={() => setState('gone')}
            onAnimationEnd={(e) => e.animationName === 'pt-splash-out' && setState('gone')}
            className={`bg-sidebar fixed inset-0 z-50 flex flex-col items-center justify-center gap-10 text-white ${state === 'leaving' ? 'pt-splash-out pointer-events-none' : ''}`}
        >
            <div className="flex flex-col items-center gap-5">
                <ParkingMark className="pt-logo-in size-28" />
                <div className="pt-word-in text-center">
                    <p className="text-3xl font-extrabold">Parking Token</p>
                    <p className="text-brand-mango mt-1 text-sm font-semibold">Scan the plate. Hand the token. Done.</p>
                </div>
            </div>
            <CarLoader label="Opening the gate" />
        </div>
    );
}
