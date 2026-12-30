import { AdminPage } from '@/components/admin-page';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { Stat } from '@/components/stat';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMinutes, formatRupees } from '@/lib/format';
import { type Paginated, type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { ArrowRightFromLine, ArrowRightToLine, Clock, IndianRupee, Smartphone } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

type Row = {
    id: number;
    name: string;
    phone: string;
    active: boolean;
    branch: string | null;
    entries: number;
    exits: number;
    cash: number;
    upi: number;
    minutes: number;
};
type Totals = { entries: number; exits: number; cash: number; upi: number; minutes: number };
type Filters = { branch: number | null; attendant: number | null; from: string; to: string };
type Option = { id: number; name: string };

interface Props {
    rows: Paginated<Row>;
    totals: Totals;
    branches: Option[];
    attendantOptions: Option[];
    filters: Filters;
    timezone: string;
}

const selectClass =
    'border-input bg-background focus-visible:ring-ring h-9 rounded-md border px-3 text-sm shadow-xs focus-visible:ring-2 focus-visible:outline-none';

export default function AttendantActivity({ rows, totals, branches, attendantOptions, filters, timezone }: Props) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [form, setForm] = useState({
        branch: filters.branch ? String(filters.branch) : '',
        attendant: filters.attendant ? String(filters.attendant) : '',
        from: filters.from,
        to: filters.to,
    });

    const apply: FormEventHandler = (e) => {
        e.preventDefault();
        const query = Object.fromEntries(Object.entries(form).filter(([, v]) => v !== ''));
        router.get(route('attendants.activity'), query, { preserveState: true, replace: true });
    };

    return (
        <AdminPage
            title="Attendant activity"
            breadcrumbs={[
                { title: 'Attendants', href: '/attendants' },
                { title: 'Activity', href: '/attendants/activity' },
            ]}
        >
            <PageHeader
                title="Attendant activity"
                description={`Vehicles, collections and time signed in, by attendant. Days run midnight to midnight, ${timezone} time.`}
            />

            <form onSubmit={apply} className="bg-card flex flex-wrap items-end gap-3 rounded-xl border p-4">
                <div className="grid gap-1.5">
                    <Label htmlFor="branch">Branch</Label>
                    <select id="branch" className={selectClass} value={form.branch} onChange={(e) => setForm({ ...form, branch: e.target.value })}>
                        <option value="">All branches</option>
                        {branches.map((b) => (
                            <option key={b.id} value={b.id}>
                                {b.name}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="attendant">Attendant</Label>
                    <select
                        id="attendant"
                        className={selectClass}
                        value={form.attendant}
                        onChange={(e) => setForm({ ...form, attendant: e.target.value })}
                    >
                        <option value="">All attendants</option>
                        {attendantOptions.map((a) => (
                            <option key={a.id} value={a.id}>
                                {a.name}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="from">From</Label>
                    <Input id="from" type="date" value={form.from} max={form.to} onChange={(e) => setForm({ ...form, from: e.target.value })} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="to">To</Label>
                    <Input id="to" type="date" value={form.to} min={form.from} onChange={(e) => setForm({ ...form, to: e.target.value })} />
                </div>
                <Button type="submit">Show</Button>
                <div className="basis-full">
                    <InputError message={errors.to ?? errors.from ?? errors.branch ?? errors.attendant} />
                </div>
            </form>

            <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
                <Stat label="Entries" value={totals.entries} icon={ArrowRightToLine} />
                <Stat label="Exits" value={totals.exits} icon={ArrowRightFromLine} />
                <Stat label="Cash" value={formatRupees(totals.cash)} icon={IndianRupee} />
                <Stat label="GPay / UPI" value={formatRupees(totals.upi)} icon={Smartphone} />
                <Stat label="Signed in" value={formatMinutes(totals.minutes)} icon={Clock} />
            </div>

            <div className="bg-card overflow-x-auto rounded-xl border">
                <table className="w-full text-sm">
                    <thead className="text-muted-foreground border-b text-left">
                        <tr>
                            <th className="px-4 py-3 font-medium">Attendant</th>
                            <th className="px-4 py-3 text-right font-medium">Entries</th>
                            <th className="px-4 py-3 text-right font-medium">Exits</th>
                            <th className="px-4 py-3 text-right font-medium">Cash</th>
                            <th className="px-4 py-3 text-right font-medium">GPay / UPI</th>
                            <th className="px-4 py-3 text-right font-medium">Signed in</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {rows.data.length === 0 && (
                            <tr>
                                <td colSpan={6} className="text-muted-foreground px-4 py-8 text-center">
                                    No attendants match these filters.
                                </td>
                            </tr>
                        )}
                        {rows.data.map((r) => (
                            <tr key={r.id}>
                                <td className="px-4 py-3">
                                    <div className="font-medium">{r.name}</div>
                                    <div className="text-muted-foreground text-xs">
                                        {[r.branch ?? 'No branch', r.phone, r.active ? null : 'Switched off'].filter(Boolean).join(' · ')}
                                    </div>
                                </td>
                                <td className="px-4 py-3 text-right tabular-nums">{r.entries}</td>
                                <td className="px-4 py-3 text-right tabular-nums">{r.exits}</td>
                                <td className="px-4 py-3 text-right tabular-nums">{formatRupees(r.cash)}</td>
                                <td className="px-4 py-3 text-right tabular-nums">{formatRupees(r.upi)}</td>
                                <td className="px-4 py-3 text-right tabular-nums">{formatMinutes(r.minutes)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <Pagination page={rows} />
        </AdminPage>
    );
}
