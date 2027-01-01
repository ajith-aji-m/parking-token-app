import { AdminPage } from '@/components/admin-page';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { PlateLink } from '@/components/plate-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDay, formatRupeesExact, formatTime } from '@/lib/format';
import { paymentMethodLabels, type PaymentMethod } from '@/lib/visits';
import { type Paginated, type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

type Payment = {
    id: string;
    visit_id: string;
    amount: string;
    method: PaymentMethod;
    ref_no: string | null;
    paid_at: string;
    plate: string;
    branch: string;
    timezone: string;
    attendant: string | null;
};
type Day = { period: string; branch_id: number; branch: string; payments: number; cash: string; upi: string; total: string };

interface Props {
    payments: Paginated<Payment>;
    days: Day[];
    branches: { id: number; name: string }[];
    filters: { branch: number | null; method: PaymentMethod | null; from: string; to: string };
    maxDays: number;
}

const selectClass =
    'border-input bg-background focus-visible:ring-ring h-9 rounded-md border px-3 text-sm shadow-xs focus-visible:ring-2 focus-visible:outline-none';

export default function PaymentsIndex({ payments, days, branches, filters, maxDays }: Props) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [form, setForm] = useState({
        branch: filters.branch ? String(filters.branch) : '',
        method: filters.method ?? '',
        from: filters.from,
        to: filters.to,
    });
    const set = (field: keyof typeof form) => (e: { target: { value: string } }) => setForm({ ...form, [field]: e.target.value });
    const sum = (field: 'cash' | 'upi' | 'total') => days.reduce((total, d) => total + Number(d[field]), 0);

    const apply: FormEventHandler = (e) => {
        e.preventDefault();
        const query = Object.fromEntries(Object.entries(form).filter(([, v]) => v !== ''));
        router.get(route('payments.index'), query, { preserveState: 'errors', replace: true });
    };

    return (
        <AdminPage title="Payments" breadcrumbs={[{ title: 'Payments', href: '/payments' }]}>
            <PageHeader title="Payments" description={`Daily totals and every payment, for up to ${maxDays} days at a time.`} />

            <form onSubmit={apply} className="bg-card flex flex-wrap items-end gap-3 rounded-xl border p-4">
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
                    <Label htmlFor="method">Paid by</Label>
                    <select id="method" className={selectClass} value={form.method} onChange={set('method')}>
                        <option value="">Any method</option>
                        {Object.entries(paymentMethodLabels).map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="from">From</Label>
                    <Input id="from" type="date" value={form.from} max={form.to} onChange={set('from')} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="to">To</Label>
                    <Input id="to" type="date" value={form.to} min={form.from} onChange={set('to')} />
                </div>
                <Button type="submit">Show</Button>
                <div className="basis-full empty:hidden">
                    <InputError message={errors.to ?? errors.from ?? errors.method ?? errors.branch} />
                </div>
            </form>

            <section aria-labelledby="days-heading" className="space-y-3">
                <h2 id="days-heading" className="text-base font-semibold">
                    Daily totals
                </h2>
                <div className="bg-card max-h-96 overflow-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground border-b text-left">
                            <tr>
                                <th className="px-4 py-3 font-medium">Day</th>
                                <th className="px-4 py-3 font-medium">Branch</th>
                                <th className="px-4 py-3 text-right font-medium">Payments</th>
                                <th className="px-4 py-3 text-right font-medium">Cash</th>
                                <th className="px-4 py-3 text-right font-medium">UPI and online</th>
                                <th className="px-4 py-3 text-right font-medium">Total</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {days.length === 0 && (
                                <tr>
                                    <td colSpan={6} className="text-muted-foreground px-4 py-8 text-center">
                                        Nothing was collected in these days.
                                    </td>
                                </tr>
                            )}
                            {days.map((d) => (
                                <tr key={`${d.period}-${d.branch_id}`}>
                                    <td className="px-4 py-3 whitespace-nowrap">{formatDay(d.period)}</td>
                                    <td className="px-4 py-3">{d.branch}</td>
                                    <td className="px-4 py-3 text-right tabular-nums">{d.payments}</td>
                                    <td className="px-4 py-3 text-right tabular-nums">{formatRupeesExact(d.cash)}</td>
                                    <td className="px-4 py-3 text-right tabular-nums">{formatRupeesExact(d.upi)}</td>
                                    <td className="px-4 py-3 text-right font-semibold tabular-nums">{formatRupeesExact(d.total)}</td>
                                </tr>
                            ))}
                        </tbody>
                        {days.length > 1 && (
                            <tfoot className="border-t font-semibold">
                                <tr>
                                    <td className="px-4 py-3" colSpan={3}>
                                        All days
                                    </td>
                                    <td className="px-4 py-3 text-right tabular-nums">{formatRupeesExact(sum('cash'))}</td>
                                    <td className="px-4 py-3 text-right tabular-nums">{formatRupeesExact(sum('upi'))}</td>
                                    <td className="px-4 py-3 text-right tabular-nums">{formatRupeesExact(sum('total'))}</td>
                                </tr>
                            </tfoot>
                        )}
                    </table>
                </div>
            </section>

            <section aria-labelledby="payments-heading" className="space-y-3">
                <h2 id="payments-heading" className="text-base font-semibold">
                    {filters.method ? `${paymentMethodLabels[filters.method]} payments` : 'All payments'}
                </h2>
                <div className="bg-card overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground border-b text-left">
                            <tr>
                                <th className="px-4 py-3 font-medium">Plate</th>
                                <th className="px-4 py-3 font-medium">Branch</th>
                                <th className="px-4 py-3 font-medium">Paid at</th>
                                <th className="px-4 py-3 font-medium">Paid by</th>
                                <th className="px-4 py-3 font-medium">Attendant</th>
                                <th className="px-4 py-3 text-right font-medium">Amount</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {payments.data.length === 0 && (
                                <tr>
                                    <td colSpan={6} className="text-muted-foreground px-4 py-8 text-center">
                                        No payments match these filters.
                                    </td>
                                </tr>
                            )}
                            {payments.data.map((p) => (
                                <tr key={p.id}>
                                    <td className="px-4 py-3">
                                        <PlateLink id={p.visit_id} plate={p.plate} />
                                    </td>
                                    <td className="px-4 py-3">{p.branch}</td>
                                    <td className="px-4 py-3 whitespace-nowrap tabular-nums">{formatTime(p.paid_at, p.timezone)}</td>
                                    <td className="px-4 py-3">
                                        {paymentMethodLabels[p.method]}
                                        {p.ref_no && <div className="text-muted-foreground text-xs">Ref {p.ref_no}</div>}
                                    </td>
                                    <td className="px-4 py-3">{p.attendant ?? '–'}</td>
                                    <td className="px-4 py-3 text-right tabular-nums">{formatRupeesExact(p.amount)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <Pagination page={payments} />
            </section>
        </AdminPage>
    );
}
