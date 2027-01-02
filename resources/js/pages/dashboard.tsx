import { AdminPage } from '@/components/admin-page';
import { type BranchAlert, BranchAlerts } from '@/components/branch-alerts';
import { BranchPicker } from '@/components/branch-picker';
import { LiveDot } from '@/components/live-dot';
import { OnlineAttendants } from '@/components/online-attendants';
import { PageHeader } from '@/components/page-header';
import { PlateLink } from '@/components/plate-link';
import { Stat } from '@/components/stat';
import { useLiveUpdates } from '@/hooks/use-live-updates';
import { formatRupees, formatTime } from '@/lib/format';
import { type SharedData } from '@/types';
import { usePage, usePoll } from '@inertiajs/react';
import { Car, IndianRupee, MapPin, Smartphone, Users } from 'lucide-react';

type Stats = { branches: number; attendants: number; inside: number; todayEntries: number; cash: number; upi: number };
type Recent = {
    id: string;
    plate: string;
    token_no: string;
    entry_at: string;
    status: string;
    fee: string | null;
    lot: { name: string };
    vehicle_type: { name: string };
    entry_user: { name: string } | null;
};

interface Props {
    branches: { id: number; name: string }[];
    branchId: number | null;
    stats: Stats;
    alerts: BranchAlert[];
    byAttendant: { id: number; name: string; total: string; exits: number }[];
    recent: Recent[];
}

export default function Dashboard({ branches, branchId, stats, alerts, byAttendant, recent }: Props) {
    const { auth } = usePage<SharedData>().props;
    const live = useLiveUpdates(['stats', 'alerts', 'byAttendant', 'recent']);
    // A stay passes its limit without any gate activity, so check every few minutes too.
    usePoll(300_000, { only: ['alerts'] });

    return (
        <AdminPage title="Today" breadcrumbs={[{ title: 'Today', href: '/dashboard' }]}>
            <PageHeader
                title="Today"
                description={auth.organisation?.name}
                actions={
                    <>
                        <LiveDot live={live} />
                        <BranchPicker branches={branches} value={branchId} routeName="dashboard" />
                    </>
                }
            />

            <BranchAlerts alerts={alerts} />

            <div className="pt-stagger grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <Stat label="Vehicles inside" value={stats.inside} icon={Car} />
                <Stat label="Cash today" value={formatRupees(stats.cash)} icon={IndianRupee} />
                <Stat label="GPay / UPI today" value={formatRupees(stats.upi)} icon={Smartphone} />
                <Stat label="Entries today" value={stats.todayEntries} icon={Car} />
                <Stat label="Branches" value={stats.branches} icon={MapPin} />
                <Stat label="Active attendants" value={stats.attendants} icon={Users} />
            </div>

            <OnlineAttendants branches={branchId ? branches.filter((b) => b.id === branchId) : branches} />

            <div className="grid gap-4 lg:grid-cols-5">
                <section className="bg-card rounded-xl border lg:col-span-3">
                    <h2 className="border-b px-4 py-3 text-sm font-semibold">Latest entries</h2>
                    {recent.length === 0 ? (
                        <p className="text-muted-foreground px-4 py-6 text-sm">No entries yet. They show here as soon as an attendant makes one.</p>
                    ) : (
                        <ul className="divide-y">
                            {recent.map((v) => (
                                <li key={v.id} className="flex items-center justify-between gap-3 px-4 py-2.5 text-sm">
                                    <div>
                                        <PlateLink id={v.id} plate={v.plate} />
                                        <div className="text-muted-foreground text-xs">
                                            {v.vehicle_type.name} · {v.lot.name} · {v.entry_user?.name ?? 'Unknown'}
                                        </div>
                                    </div>
                                    <div className="text-right">
                                        <div className="tabular-nums">{formatTime(v.entry_at)}</div>
                                        <div className="text-muted-foreground text-xs">
                                            {v.status === 'inside' ? 'Inside' : v.fee ? formatRupees(v.fee) : v.status}
                                        </div>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="bg-card rounded-xl border lg:col-span-2">
                    <h2 className="border-b px-4 py-3 text-sm font-semibold">Collected by attendant</h2>
                    {byAttendant.length === 0 ? (
                        <p className="text-muted-foreground px-4 py-6 text-sm">Nothing collected yet today.</p>
                    ) : (
                        <ul className="divide-y">
                            {byAttendant.map((a) => (
                                <li key={a.id} className="flex justify-between px-4 py-2.5 text-sm">
                                    <span>{a.name}</span>
                                    <span className="tabular-nums">
                                        {formatRupees(a.total)} <span className="text-muted-foreground text-xs">({a.exits} exits)</span>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </AdminPage>
    );
}
