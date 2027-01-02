import { type LucideIcon } from 'lucide-react';

export function Stat({ label, value, icon: Icon }: { label: string; value: string | number; icon: LucideIcon }) {
    return (
        <div className="bg-card rounded-xl border p-4 shadow-xs">
            <div className="text-muted-foreground flex items-center justify-between text-sm">
                {label}
                <Icon className="text-brand-iris dark:text-brand-mango size-4" />
            </div>
            <div key={String(value)} className="pt-pop mt-2 text-2xl font-bold tabular-nums">
                {value}
            </div>
        </div>
    );
}
