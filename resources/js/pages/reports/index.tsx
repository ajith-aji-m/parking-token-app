import { AdminPage } from '@/components/admin-page';
import { ColumnChart } from '@/components/column-chart';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { PlateLink } from '@/components/plate-link';
import { ReportExports, type ReportExport } from '@/components/report-exports';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDay, formatHour, formatMinutes, formatMonth, formatRupees, formatRupeesExact, formatShortDay, formatTime } from '@/lib/format';
import { visitStatusLabels, type VisitStatus } from '@/lib/visits';
import { type Paginated, type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

type Row = { period: string; branch_id: number; branch: string; payments: number; cash: string; upi: string; total: string };
type LongStay = {
    id: string;
    plate: string;
    entry_at: string;
    status: VisitStatus;
    fee: string | null;
    branch: string;
    timezone: string;
    open_ticket_hours: number;
    vehicle_type: string;
    minutes: number;
};
type Sums = { payments: number; cash: number; upi: number; total: number };

interface Props {
    rows: Row[];
    periods: string[];
    hours: number[];
    longStays: Paginated<LongStay>;
    exports: ReportExport[];
    branches: { id: number; name: string }[];
    filters: { branch: number | null; by: 'day' | 'month'; from: string; to: string };
    limits: { day: number; month: number };
}

const selectClass =
    'border-input bg-background focus-visible:ring-ring h-9 rounded-md border px-3 text-sm shadow-xs focus-visible:ring-2 focus-visible:outline-none';
const moneySeries = [
    { label: 'Cash', color: 'var(--chart-1)' },
    { label: 'UPI and online', color: 'var(--chart-2)' },
];

const sum = (rows: Row[]): Sums =>
    rows.reduce(
        (t, r) => ({
            payments: t.payments + r.payments,
            cash: t.cash + Number(r.cash),
            upi: t.upi + Number(r.upi),
            total: t.total + Number(r.total),
        }),
        { payments: 0, cash: 0, upi: 0, total: 0 },
    );

function MoneyCells({ sums }: { sums: Sums }) {
    return (
        <>
            <td className="px-4 py-3 text-right tabular-nums">{sums.payments}</td>
            <td className="px-4 py-3 text-right tabular-nums">{formatRupeesExact(sums.cash)}</td>
            <td className="px-4 py-3 text-right tabular-nums">{formatRupeesExact(sums.upi)}</td>
            <td className="px-4 py-3 text-right font-semibold tabular-nums">{formatRupeesExact(sums.total)}</td>
        </>
    );
}

function MoneyHead({ first }: { first: string[] }) {
    return (
        <thead className="text-muted-foreground bg-card sticky top-0 border-b text-left">
            <tr>
                {first.map((h) => (
                    <th key={h} className="px-4 py-3 font-medium">
                        {h}
                    </th>
                ))}
                {['Payments', 'Cash', 'UPI and online', 'Total'].map((h) => (
                    <th key={h} className="px-4 py-3 text-right font-medium">
                        {h}
                    </th>
                ))}
            </tr>
        </thead>
    );
}

export default function Reports({ rows, periods, hours, longStays, exports, branches, filters, limits }: Props) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [form, setForm] = useState({ branch: filters.branch ? String(filters.branch) : '', by: filters.by, from: filters.from, to: filters.to });
    const set = (field: keyof typeof form) => (e: { target: { value: string } }) => setForm({ ...form, [field]: e.target.value });

    const monthly = filters.by === 'month';
    const periodName = (p: string) => (monthly ? formatMonth(p) : formatDay(p));
    const byBranch = branches.map((b) => ({ ...b, sums: sum(rows.filter((r) => r.branch_id === b.id)) })).filter((b) => b.sums.payments > 0);
    const all = sum(rows);
    const entries = hours.reduce((a, b) => a + b, 0);
    const busiest = hours.indexOf(Math.max(...hours));

    const apply: FormEventHandler = (e) => {
        e.preventDefault();
        const query = Object.fromEntries(Object.entries(form).filter(([, v]) => v !== ''));
        router.get(route('reports.index'), query, { preserveState: 'errors', replace: true });
    };

    return (
        <AdminPage title="Reports" breadcrumbs={[{ title: 'Reports', href: '/reports' }]}>
            <PageHeader
                title="Reports"
                description={`Money, busiest hours and long stays, for up to ${limits.day} days or ${limits.month} months. Months are always whole months.`}
            />

            <form onSubmit={apply} className="bg-card flex flex-wrap items-end gap-3 rounded-xl border p-4">
                <div className="grid gap-1.5">
                    <Label htmlFor="from">From</Label>
                    <Input id="from" type="date" value={form.from} max={form.to} onChange={set('from')} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="to">To</Label>
                    <Input id="to" type="date" value={form.to} min={form.from} onChange={set('to')} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="by">Totals by</Label>
                    <select id="by" className={selectClass} value={form.by} onChange={set('by')}>
                        <option value="day">Day</option>
                        <option value="month">Month</option>
                    </select>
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
                <Button type="submit">Show</Button>
                <div className="basis-full empty:hidden">
                    <InputError message={errors.to ?? errors.from ?? errors.by ?? errors.branch} />
                </div>
            </form>

            <ReportExports exports={exports} filters={filters} />

            <section aria-labelledby="money-heading" className="bg-card rounded-xl border p-4">
                <h2 id="money-heading" className="mb-3 text-base font-semibold">
                    Collected per {filters.by}
                </h2>
                {rows.length === 0 ? (
                    <p className="text-muted-foreground py-8 text-center text-sm">Nothing was collected in this time.</p>
                ) : (
                    <ColumnChart
                        label={`Collected per ${filters.by}, cash and UPI`}
                        series={moneySeries}
                        format={formatRupees}
                        points={periods.map((p) => {
                            const s = sum(rows.filter((r) => r.period === p));
                            return { key: p, label: monthly ? formatMonth(p) : formatShortDay(p), title: periodName(p), values: [s.cash, s.upi] };
                        })}
                    />
                )}
            </section>

            {rows.length > 0 && (
                <>
                    <section aria-labelledby="branch-heading" className="space-y-3">
                        <h2 id="branch-heading" className="text-base font-semibold">
                            By branch
                        </h2>
                        <div className="bg-card overflow-x-auto rounded-xl border">
                            <table className="w-full text-sm">
                                <MoneyHead first={['Branch']} />
                                <tbody className="divide-y">
                                    {byBranch.map((b) => (
                                        <tr key={b.id}>
                                            <td className="px-4 py-3">{b.name}</td>
                                            <MoneyCells sums={b.sums} />
                                        </tr>
                                    ))}
                                </tbody>
                                {byBranch.length > 1 && (
                                    <tfoot className="border-t font-semibold">
                                        <tr>
                                            <td className="px-4 py-3">All branches</td>
                                            <MoneyCells sums={all} />
                                        </tr>
                                    </tfoot>
                                )}
                            </table>
                        </div>
                    </section>

                    <section aria-labelledby="period-heading" className="space-y-3">
                        <h2 id="period-heading" className="text-base font-semibold">
                            By {filters.by} and branch
                        </h2>
                        <div className="bg-card max-h-[32rem] overflow-auto rounded-xl border">
                            <table className="w-full text-sm">
                                <MoneyHead first={[monthly ? 'Month' : 'Day', 'Branch']} />
                                <tbody className="divide-y">
                                    {rows.map((r) => (
                                        <tr key={`${r.period}-${r.branch_id}`}>
                                            <td className="px-4 py-3 whitespace-nowrap">{periodName(r.period)}</td>
                                            <td className="px-4 py-3">{r.branch}</td>
                                            <MoneyCells sums={sum([r])} />
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </>
            )}

            <section aria-labelledby="hours-heading" className="bg-card rounded-xl border p-4">
                <h2 id="hours-heading" className="text-base font-semibold">
                    Busiest hours
                </h2>
                {entries === 0 ? (
                    <p className="text-muted-foreground py-8 text-center text-sm">No vehicles came in during this time.</p>
                ) : (
                    <>
                        <p className="text-muted-foreground mb-3 text-sm">
                            {entries} vehicles came in. The busiest hour was {formatHour(busiest)} to {formatHour((busiest + 1) % 24)}, with{' '}
                            {hours[busiest]}.
                        </p>
                        <ColumnChart
                            label="Vehicles that came in, by hour of the day"
                            series={[{ label: 'came in', color: 'var(--chart-1)' }]}
                            format={(n) => n.toLocaleString('en-IN')}
                            points={hours.map((n, h) => ({
                                key: String(h),
                                label: formatHour(h),
                                title: `${formatHour(h)} to ${formatHour((h + 1) % 24)}`,
                                values: [n],
                            }))}
                        />
                    </>
                )}
            </section>

            <section aria-labelledby="stays-heading" className="space-y-3">
                <h2 id="stays-heading" className="text-base font-semibold">
                    Long stays
                </h2>
                <div className="bg-card overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground border-b text-left">
                            <tr>
                                <th className="px-4 py-3 font-medium">Plate</th>
                                <th className="px-4 py-3 font-medium">Branch</th>
                                <th className="px-4 py-3 font-medium">Time in</th>
                                <th className="px-4 py-3 font-medium">Status</th>
                                <th className="px-4 py-3 text-right font-medium">Stayed</th>
                                <th className="px-4 py-3 text-right font-medium">Limit</th>
                                <th className="px-4 py-3 text-right font-medium">Fee</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {longStays.data.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="text-muted-foreground px-4 py-8 text-center">
                                        No vehicle that came in during this time stayed past its branch&apos;s limit.
                                    </td>
                                </tr>
                            )}
                            {longStays.data.map((v) => (
                                <tr key={v.id}>
                                    <td className="px-4 py-3">
                                        <PlateLink id={v.id} plate={v.plate} />
                                        <div className="text-muted-foreground text-xs">{v.vehicle_type}</div>
                                    </td>
                                    <td className="px-4 py-3">{v.branch}</td>
                                    <td className="px-4 py-3 whitespace-nowrap tabular-nums">{formatTime(v.entry_at, v.timezone)}</td>
                                    <td className="px-4 py-3 whitespace-nowrap">{visitStatusLabels[v.status]}</td>
                                    <td className="px-4 py-3 text-right whitespace-nowrap tabular-nums">{formatMinutes(v.minutes)}</td>
                                    <td className="px-4 py-3 text-right whitespace-nowrap tabular-nums">{v.open_ticket_hours} h</td>
                                    <td className="px-4 py-3 text-right tabular-nums">{v.fee ? formatRupeesExact(v.fee) : '–'}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <Pagination page={longStays} />
            </section>
        </AdminPage>
    );
}
