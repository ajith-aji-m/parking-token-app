import { AdminPage } from '@/components/admin-page';
import { BranchPicker } from '@/components/branch-picker';
import { PageHeader } from '@/components/page-header';
import { getEcho } from '@/lib/echo';
import { formatRupees, formatTime } from '@/lib/format';
import { type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { Car, IndianRupee, MapPin, Smartphone, Users } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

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
    byAttendant: { name: string; total: string; exits: number }[];
    recent: Recent[];
}

function Stat({ label, value, icon: Icon }: { label: string; value: string | number; icon: typeof Car }) {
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

export default function Dashboard({ branches, branchId, stats, byAttendant, recent }: Props) {
    const { auth } = usePage<SharedData>().props;
    const [live, setLive] = useState(false);
    const reloadTimer = useRef<number | undefined>(undefined);

    // Live updates: each gate event triggers one partial reload, debounced so a
    // rush of cars at the gate becomes a single request.
    useEffect(() => {
        const echo = getEcho();
        const orgId = auth.organisation?.id;
        if (!echo || !orgId) return;

        const channel = echo.private(`organisation.${orgId}`);
        channel.listen('.lot.activity', () => {
            window.clearTimeout(reloadTimer.current);
            reloadTimer.current = window.setTimeout(() => router.reload({ only: ['stats', 'byAttendant', 'recent'] }), 400);
        });
        channel.subscribed(() => setLive(true));
        channel.error(() => setLive(false));

        return () => {
            window.clearTimeout(reloadTimer.current);
            echo.leave(`organisation.${orgId}`);
        };
    }, [auth.organisation?.id]);

    return (
        <AdminPage title="Today" breadcrumbs={[{ title: 'Today', href: '/dashboard' }]}>
            <PageHeader
                title="Today"
                description={auth.organisation?.name}
                actions={
                    <>
                        <span className="text-muted-foreground flex items-center gap-1.5 text-xs" aria-live="polite">
                            <span className={`size-2 rounded-full ${live ? 'bg-green-500' : 'bg-orange-400'}`} />
                            {live ? 'Live' : 'Not live'}
                        </span>
                        <BranchPicker branches={branches} value={branchId} routeName="dashboard" />
                    </>
                }
            />

            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <Stat label="Vehicles inside" value={stats.inside} icon={Car} />
                <Stat label="Cash today" value={formatRupees(stats.cash)} icon={IndianRupee} />
                <Stat label="GPay / UPI today" value={formatRupees(stats.upi)} icon={Smartphone} />
                <Stat label="Entries today" value={stats.todayEntries} icon={Car} />
                <Stat label="Branches" value={stats.branches} icon={MapPin} />
                <Stat label="Active attendants" value={stats.attendants} icon={Users} />
            </div>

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
                                        <div className="font-mono font-semibold tracking-wide">{v.plate}</div>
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
                                <li key={a.name} className="flex justify-between px-4 py-2.5 text-sm">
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
