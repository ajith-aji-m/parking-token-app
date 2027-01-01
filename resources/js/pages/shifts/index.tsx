import { AdminPage } from '@/components/admin-page';
import { FormField } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { formatRupeesExact, formatTime } from '@/lib/format';
import { type Paginated } from '@/types';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

type Shift = {
    id: number;
    started_at: string;
    ended_at: string | null;
    cash: string;
    upi: string;
    cash_handed_over: string | null;
    difference: string | null;
    checked_at: string | null;
    checked_by: string | null;
    attendant: string;
    branch: string;
    timezone: string;
};

interface Props {
    shifts: Paginated<Shift>;
    branches: { id: number; name: string }[];
    filters: { branch: number | null; date: string | null };
}

const selectClass =
    'border-input bg-background focus-visible:ring-ring h-9 rounded-md border px-3 text-sm shadow-xs focus-visible:ring-2 focus-visible:outline-none';

function differenceLabel(value: number) {
    if (value === 0) return 'Matches';
    return value < 0 ? `${formatRupeesExact(-value)} short` : `${formatRupeesExact(value)} over`;
}

function CheckForm({ shift, onDone }: { shift: Shift; onDone: () => void }) {
    const { data, setData, patch, processing, errors } = useForm({ cash_handed_over: shift.cash_handed_over ?? '' });
    const difference = Math.round((Number(data.cash_handed_over) - Number(shift.cash)) * 100) / 100;

    return (
        <form
            className="grid gap-4"
            onSubmit={(e) => {
                e.preventDefault();
                patch(route('shifts.check', shift.id), { preserveScroll: true, onSuccess: onDone });
            }}
        >
            <FormField id="cash_handed_over" label="Cash handed over (₹)" error={errors.cash_handed_over}>
                <Input
                    id="cash_handed_over"
                    type="number"
                    required
                    min={0}
                    step="0.01"
                    value={data.cash_handed_over}
                    onChange={(e) => setData('cash_handed_over', e.target.value)}
                />
            </FormField>
            <p className="text-sm" aria-live="polite">
                Expected {formatRupeesExact(shift.cash)}
                {data.cash_handed_over !== '' && <strong> · {differenceLabel(difference)}</strong>}
            </p>
            <DialogFooter className="gap-2">
                <DialogClose asChild>
                    <Button type="button" variant="outline">
                        Cancel
                    </Button>
                </DialogClose>
                <Button type="submit" disabled={processing || data.cash_handed_over === ''}>
                    Mark checked
                </Button>
            </DialogFooter>
        </form>
    );
}

export default function ShiftsIndex({ shifts, branches, filters }: Props) {
    const [checking, setChecking] = useState<Shift | null>(null);

    const filter = (next: Partial<{ branch: string; date: string }>) => {
        const query = { branch: filters.branch ? String(filters.branch) : '', date: filters.date ?? '', ...next };
        router.get(route('shifts.index'), Object.fromEntries(Object.entries(query).filter(([, v]) => v)), { preserveState: true, replace: true });
    };

    return (
        <AdminPage title="Shifts" breadcrumbs={[{ title: 'Shifts', href: '/shifts' }]}>
            <PageHeader
                title="Shifts"
                description="Count the cash an attendant hands over and check it against what they collected."
                actions={
                    <>
                        <select
                            aria-label="Branch"
                            className={selectClass}
                            value={filters.branch ?? ''}
                            onChange={(e) => filter({ branch: e.target.value })}
                        >
                            <option value="">All branches</option>
                            {branches.map((b) => (
                                <option key={b.id} value={b.id}>
                                    {b.name}
                                </option>
                            ))}
                        </select>
                        <Input
                            type="date"
                            aria-label="Day the shift started"
                            className="w-auto"
                            value={filters.date ?? ''}
                            onChange={(e) => filter({ date: e.target.value })}
                        />
                    </>
                }
            />

            <div className="bg-card overflow-x-auto rounded-xl border">
                <table className="w-full text-sm">
                    <thead className="text-muted-foreground border-b text-left">
                        <tr>
                            <th className="px-4 py-3 font-medium">Attendant</th>
                            <th className="px-4 py-3 font-medium">Started</th>
                            <th className="px-4 py-3 font-medium">Ended</th>
                            <th className="px-4 py-3 text-right font-medium">GPay / UPI</th>
                            <th className="px-4 py-3 text-right font-medium">Cash expected</th>
                            <th className="px-4 py-3 text-right font-medium">Handed over</th>
                            <th className="px-4 py-3 text-right font-medium">Difference</th>
                            <th className="px-4 py-3" />
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {shifts.data.length === 0 && (
                            <tr>
                                <td colSpan={8} className="text-muted-foreground px-4 py-8 text-center">
                                    No shifts here yet.
                                </td>
                            </tr>
                        )}
                        {shifts.data.map((s) => (
                            <tr key={s.id}>
                                <td className="px-4 py-3">
                                    <div className="font-medium">{s.attendant}</div>
                                    <div className="text-muted-foreground text-xs">{s.branch}</div>
                                </td>
                                <td className="px-4 py-3 whitespace-nowrap tabular-nums">{formatTime(s.started_at, s.timezone)}</td>
                                <td className="px-4 py-3 whitespace-nowrap tabular-nums">
                                    {s.ended_at ? formatTime(s.ended_at, s.timezone) : <Badge variant="secondary">Still open</Badge>}
                                </td>
                                <td className="px-4 py-3 text-right tabular-nums">{formatRupeesExact(s.upi)}</td>
                                <td className="px-4 py-3 text-right tabular-nums">
                                    {formatRupeesExact(s.cash)}
                                    {!s.ended_at && <div className="text-muted-foreground text-xs">so far</div>}
                                </td>
                                <td className="px-4 py-3 text-right tabular-nums">
                                    {s.cash_handed_over === null ? '–' : formatRupeesExact(s.cash_handed_over)}
                                </td>
                                <td className="px-4 py-3 text-right whitespace-nowrap tabular-nums">
                                    {s.difference === null ? (
                                        '–'
                                    ) : Number(s.difference) === 0 ? (
                                        'Matches'
                                    ) : (
                                        <Badge variant={Number(s.difference) < 0 ? 'destructive' : 'default'}>
                                            {differenceLabel(Number(s.difference))}
                                        </Badge>
                                    )}
                                </td>
                                <td className="px-4 py-3 text-right whitespace-nowrap">
                                    {s.checked_at ? (
                                        <span className="text-muted-foreground text-xs">Checked by {s.checked_by ?? 'a former admin'}</span>
                                    ) : (
                                        s.ended_at && (
                                            <Button variant="outline" size="sm" onClick={() => setChecking(s)}>
                                                Check
                                            </Button>
                                        )
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <Pagination page={shifts} />

            <Dialog open={!!checking} onOpenChange={(open) => !open && setChecking(null)}>
                <DialogContent>
                    <DialogTitle>Check {checking?.attendant}'s shift</DialogTitle>
                    <DialogDescription>Count the cash and enter it here. Once checked, the amount can't be changed.</DialogDescription>
                    {checking && <CheckForm key={checking.id} shift={checking} onDone={() => setChecking(null)} />}
                </DialogContent>
            </Dialog>
        </AdminPage>
    );
}
