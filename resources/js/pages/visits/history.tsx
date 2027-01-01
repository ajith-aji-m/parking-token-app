import { AdminPage } from '@/components/admin-page';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMinutes, formatRupees, formatTime } from '@/lib/format';
import { type Paginated, type SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

const statusLabels = { inside: 'Inside', exited: 'Exited', closed_no_exit: 'Closed, no exit', cancelled: 'Cancelled' };
type Status = keyof typeof statusLabels;

type HistoryVisit = {
    id: string;
    plate: string;
    token_no: string;
    entry_at: string;
    left_at: string | null;
    minutes: number | null;
    fee: string | null;
    status: Status;
    branch: string;
    timezone: string;
    vehicle_type: string;
};

interface Props {
    visits: Paginated<HistoryVisit>;
    branches: { id: number; name: string }[];
    filters: { plate: string | null; branch: number | null; status: Status | null; from: string | null; to: string | null };
    recentOnly: boolean;
    timezone: string;
}

const selectClass =
    'border-input bg-background focus-visible:ring-ring h-9 rounded-md border px-3 text-sm shadow-xs focus-visible:ring-2 focus-visible:outline-none';

export default function VisitHistory({ visits, branches, filters, recentOnly, timezone }: Props) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [form, setForm] = useState({
        plate: filters.plate ?? '',
        branch: filters.branch ? String(filters.branch) : '',
        status: filters.status ?? '',
        from: filters.from ?? '',
        to: filters.to ?? '',
    });
    const set = (field: keyof typeof form) => (e: { target: { value: string } }) => setForm({ ...form, [field]: e.target.value });

    const search: FormEventHandler = (e) => {
        e.preventDefault();
        // The form restarts from the server's filters, unless there are errors to fix.
        const query = Object.fromEntries(Object.entries(form).filter(([, v]) => v !== ''));
        router.get(route('visits.history'), query, { preserveState: 'errors', replace: true });
    };

    return (
        <AdminPage title="History" breadcrumbs={[{ title: 'History', href: '/visits/history' }]}>
            <PageHeader
                title="History"
                description={
                    recentOnly
                        ? 'Vehicles that came in over the last 7 days. Search a plate to look through all dates.'
                        : `Dates are the day a vehicle came in, ${timezone} time.`
                }
            />

            <form onSubmit={search} className="bg-card flex flex-wrap items-end gap-3 rounded-xl border p-4">
                <div className="grid gap-1.5">
                    <Label htmlFor="plate">Plate starts with</Label>
                    <Input id="plate" type="search" className="uppercase" maxLength={20} value={form.plate} onChange={set('plate')} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="branch">Branch</Label>
                    <select id="branch" className={selectClass} value={form.branch} onChange={set('branch')}>
                        <option value="">All branches</option>
                        {branches.map((b) => (
                            <option key={b.id} value={b.id}>
                                {b.name}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="status">Status</Label>
                    <select id="status" className={selectClass} value={form.status} onChange={set('status')}>
                        <option value="">Any status</option>
                        {Object.entries(statusLabels).map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="from">From</Label>
                    <Input id="from" type="date" value={form.from} max={form.to || undefined} onChange={set('from')} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="to">To</Label>
                    <Input id="to" type="date" value={form.to} min={form.from || undefined} onChange={set('to')} />
                </div>
                <Button type="submit">Search</Button>
                <Button variant="ghost" asChild>
                    <Link href={route('visits.history')}>Clear</Link>
                </Button>
                <div className="basis-full empty:hidden">
                    <InputError message={errors.plate ?? errors.to ?? errors.from ?? errors.status ?? errors.branch} />
                </div>
            </form>

            <div className="bg-card overflow-x-auto rounded-xl border">
                <table className="w-full text-sm">
                    <thead className="text-muted-foreground border-b text-left">
                        <tr>
                            <th className="px-4 py-3 font-medium">Plate</th>
                            <th className="px-4 py-3 font-medium">Type</th>
                            <th className="px-4 py-3 font-medium">Branch</th>
                            <th className="px-4 py-3 font-medium">Time in</th>
                            <th className="px-4 py-3 font-medium">Time out</th>
                            <th className="px-4 py-3 font-medium">Stay</th>
                            <th className="px-4 py-3 font-medium">Status</th>
                            <th className="px-4 py-3 text-right font-medium">Fee</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {visits.data.length === 0 && (
                            <tr>
                                <td colSpan={8} className="text-muted-foreground px-4 py-8 text-center">
                                    No visits match this search.
                                </td>
                            </tr>
                        )}
                        {visits.data.map((v) => (
                            <tr key={v.id}>
                                <td className="px-4 py-3">
                                    <div className="font-mono font-semibold tracking-wide">{v.plate}</div>
                                    <div className="text-muted-foreground text-xs">{v.token_no}</div>
                                </td>
                                <td className="px-4 py-3">{v.vehicle_type}</td>
                                <td className="px-4 py-3">{v.branch}</td>
                                <td className="px-4 py-3 whitespace-nowrap tabular-nums">{formatTime(v.entry_at, v.timezone)}</td>
                                <td className="px-4 py-3 whitespace-nowrap tabular-nums">{v.left_at ? formatTime(v.left_at, v.timezone) : '–'}</td>
                                <td className="px-4 py-3 whitespace-nowrap tabular-nums">{v.minutes === null ? '–' : formatMinutes(v.minutes)}</td>
                                <td className="px-4 py-3 whitespace-nowrap">{statusLabels[v.status]}</td>
                                <td className="px-4 py-3 text-right tabular-nums">{v.fee === null ? '–' : formatRupees(v.fee)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <Pagination page={visits} />
        </AdminPage>
    );
}
