import { AdminPage } from '@/components/admin-page';
import { BranchPicker } from '@/components/branch-picker';
import { LiveDot } from '@/components/live-dot';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { PlateLink } from '@/components/plate-link';
import { Badge } from '@/components/ui/badge';
import { useLiveUpdates } from '@/hooks/use-live-updates';
import { formatMinutes, formatRupees, formatTime } from '@/lib/format';
import { type Paginated } from '@/types';
import { usePoll } from '@inertiajs/react';

type InsideVisit = {
    id: string;
    plate: string;
    token_no: string;
    entry_at: string;
    branch: string;
    timezone: string;
    vehicle_type: string;
    attendant: string | null;
    minutes: number;
    fee: number | null;
    long_stay: boolean;
};

interface Props {
    branches: { id: number; name: string }[];
    branchId: number | null;
    visits: Paginated<InsideVisit>;
    stats: { inside: number; longStays: number };
}

export default function VehiclesInside({ branches, branchId, visits, stats }: Props) {
    const live = useLiveUpdates(['visits', 'stats']);
    // Time inside and fees grow on their own, so refresh them every minute too.
    usePoll(60_000, { only: ['visits', 'stats'] });

    return (
        <AdminPage title="Vehicles inside" breadcrumbs={[{ title: 'Vehicles inside', href: '/visits/inside' }]}>
            <PageHeader
                title="Vehicles inside"
                description="Longest stay first. The fee is what each vehicle would pay if it left now."
                actions={
                    <>
                        <LiveDot live={live} />
                        <BranchPicker branches={branches} value={branchId} routeName="visits.inside" />
                    </>
                }
            />

            <div className="flex flex-wrap items-center gap-2 text-sm">
                <span>
                    <strong className="tabular-nums">{stats.inside}</strong> inside
                </span>
                {stats.longStays > 0 && (
                    <Badge>
                        {stats.longStays} long {stats.longStays === 1 ? 'stay' : 'stays'}
                    </Badge>
                )}
            </div>

            <div className="bg-card overflow-x-auto rounded-xl border">
                <table className="w-full text-sm">
                    <thead className="text-muted-foreground border-b text-left">
                        <tr>
                            <th className="px-4 py-3 font-medium">Plate</th>
                            <th className="px-4 py-3 font-medium">Type</th>
                            {!branchId && <th className="px-4 py-3 font-medium">Branch</th>}
                            <th className="px-4 py-3 font-medium">Time in</th>
                            <th className="px-4 py-3 font-medium">Inside for</th>
                            <th className="px-4 py-3 font-medium">Attendant</th>
                            <th className="px-4 py-3 text-right font-medium">Fee so far</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {visits.data.length === 0 && (
                            <tr>
                                <td colSpan={branchId ? 6 : 7} className="text-muted-foreground px-4 py-8 text-center">
                                    No vehicles inside right now.
                                </td>
                            </tr>
                        )}
                        {visits.data.map((v) => (
                            <tr key={v.id} className={v.long_stay ? 'bg-primary/10' : ''}>
                                <td className="px-4 py-3">
                                    <PlateLink id={v.id} plate={v.plate} />
                                    <div className="text-muted-foreground text-xs">{v.token_no}</div>
                                </td>
                                <td className="px-4 py-3">{v.vehicle_type}</td>
                                {!branchId && <td className="px-4 py-3">{v.branch}</td>}
                                <td className="px-4 py-3 whitespace-nowrap tabular-nums">{formatTime(v.entry_at, v.timezone)}</td>
                                <td className="px-4 py-3 whitespace-nowrap tabular-nums">
                                    {formatMinutes(v.minutes)}
                                    {v.long_stay && <Badge className="ml-2">Long stay</Badge>}
                                </td>
                                <td className="px-4 py-3">{v.attendant ?? 'Unknown'}</td>
                                <td className="px-4 py-3 text-right whitespace-nowrap tabular-nums">
                                    {v.fee === null ? <span className="text-muted-foreground">No rate set</span> : formatRupees(v.fee)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <Pagination page={visits} />
        </AdminPage>
    );
}
