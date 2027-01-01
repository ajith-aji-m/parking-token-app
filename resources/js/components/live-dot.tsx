export function LiveDot({ live }: { live: boolean }) {
    return (
        <span className="text-muted-foreground flex items-center gap-1.5 text-xs" aria-live="polite">
            <span className={`size-2 rounded-full ${live ? 'bg-green-500' : 'bg-orange-400'}`} />
            {live ? 'Live' : 'Not live'}
        </span>
    );
}
