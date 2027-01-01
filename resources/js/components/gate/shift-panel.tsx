import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatRupeesExact, formatTime } from '@/lib/format';
import { endShift, getShift, unsentCount, type Shift } from '@/lib/gate';
import { useEffect, useState, type FormEvent } from 'react';

/** The open shift's totals, and ending it with a cash count. */
export function ShiftPanel({
    shift,
    timezone,
    onError,
    onChange,
}: {
    shift: Shift;
    timezone: string;
    onError: (error: unknown) => string;
    onChange: (shift: Shift | null) => void;
}) {
    const [cash, setCash] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        getShift()
            .then(onChange)
            .catch((e) => setError(onError(e)));
        // Once, when the tab is opened.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const end = async (e: FormEvent) => {
        e.preventDefault();
        if (unsentCount()) return setError('Some vehicles are not sent yet. Wait for the connection, then end the shift.');
        setBusy(true);
        setError('');
        try {
            onChange(await endShift(shift.id, cash));
        } catch (e) {
            setError(onError(e));
            setBusy(false);
        }
    };

    return (
        <form onSubmit={end} className="bg-card space-y-5 rounded-3xl p-5 shadow-lg">
            <dl className="grid grid-cols-2 gap-4 text-sm">
                <div className="col-span-2">
                    <dt className="text-muted-foreground">Started</dt>
                    <dd className="font-medium">{formatTime(shift.started_at, timezone)}</dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Cash</dt>
                    <dd className="text-2xl font-semibold">{formatRupeesExact(shift.cash_expected)}</dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">UPI</dt>
                    <dd className="text-2xl font-semibold">{formatRupeesExact(shift.upi_total)}</dd>
                </div>
            </dl>
            <FormField id="cash" label="Cash you counted (₹)" hint="Count it, then end the shift and hand it over.">
                <Input
                    id="cash"
                    type="number"
                    inputMode="decimal"
                    min="0"
                    step="0.01"
                    required
                    value={cash}
                    onChange={(e) => setCash(e.target.value)}
                    className="h-12 text-lg md:text-lg"
                />
            </FormField>
            {error && (
                <p role="alert" className="text-destructive text-sm">
                    {error}
                </p>
            )}
            <Button className="h-15 w-full rounded-2xl text-lg font-bold" disabled={busy || cash === ''}>
                End shift
            </Button>
        </form>
    );
}
