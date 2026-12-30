import { type LucideIcon } from 'lucide-react';

export function Stat({ label, value, icon: Icon }: { label: string; value: string | number; icon: LucideIcon }) {
    return (
        <div className="bg-card rounded-xl border p-4">
            <div className="text-muted-foreground flex items-center justify-between text-sm">
                {label}
                <Icon className="text-brand-teal dark:text-brand-yellow size-4" />
            </div>
            <div className="mt-2 text-2xl font-semibold tabular-nums">{value}</div>
        </div>
    );
}
