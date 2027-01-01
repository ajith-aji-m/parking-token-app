import { Badge } from '@/components/ui/badge';
import { Link } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';

export type BranchAlert = {
    id: number;
    name: string;
    inside: number;
    capacity: number | null;
    nearly_full: boolean;
    full: boolean;
    long_stays: number;
    open_ticket_hours: number;
};

/** Branches that are nearly full or have long stays. Each row opens that branch's vehicles. */
export function BranchAlerts({ alerts }: { alerts: BranchAlert[] }) {
    if (alerts.length === 0) return null;

    return (
        <section className="bg-card rounded-xl border" aria-live="polite">
            <h2 className="flex items-center gap-2 border-b px-4 py-3 text-sm font-semibold">
                <TriangleAlert className="size-4" /> Needs attention
            </h2>
            <ul className="divide-y">
                {alerts.map((a) => (
                    <li key={a.id}>
                        <Link
                            href={route('visits.inside', { branch: a.id })}
                            className="hover:bg-muted flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5 text-sm"
                        >
                            <span className="mr-auto font-medium">{a.name}</span>
                            {a.nearly_full && (
                                <Badge variant={a.full ? 'destructive' : 'default'}>
                                    {a.full ? 'Full' : 'Nearly full'}: {a.inside} of {a.capacity}
                                </Badge>
                            )}
                            {a.long_stays > 0 && (
                                <Badge>
                                    {a.long_stays} over {a.open_ticket_hours} h
                                </Badge>
                            )}
                        </Link>
                    </li>
                ))}
            </ul>
        </section>
    );
}
