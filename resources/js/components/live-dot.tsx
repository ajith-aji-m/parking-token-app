export function LiveDot({ live }: { live: boolean }) {
    return (
        <span className="text-muted-foreground flex items-center gap-1.5 text-xs" aria-live="polite">
            <span className="relative flex size-2">
                {live && <span className="absolute inline-flex size-full rounded-full bg-green-500 opacity-60 motion-safe:animate-ping" />}
                <span className={`relative inline-flex size-2 rounded-full ${live ? 'bg-green-500' : 'bg-orange-400'}`} />
            </span>
            {live ? 'Live' : 'Not live'}
        </span>
    );
}
