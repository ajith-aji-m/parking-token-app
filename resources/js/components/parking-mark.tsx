import { cn } from '@/lib/utils';

/** The app icon: the parking P on a rounded tile. `tone` picks a white tile (on colour) or an iris tile (on white). */
export function ParkingMark({ tone = 'white', className }: { tone?: 'white' | 'iris'; className?: string }) {
    const tile = tone === 'white' ? '#ffffff' : 'var(--brand-iris)';
    const ink = tone === 'white' ? 'var(--brand-iris)' : '#ffffff';
    return (
        <svg viewBox="0 0 48 48" aria-hidden="true" className={cn('shrink-0', className)}>
            <rect width="48" height="48" rx="15" fill={tile} />
            <path d="M17 36V12h9.5a8 8 0 0 1 0 16H17" fill="none" stroke={ink} strokeWidth="6" strokeLinecap="round" strokeLinejoin="round" />
            <circle cx="26.5" cy="20" r="3.2" fill="var(--brand-orange)" />
        </svg>
    );
}
