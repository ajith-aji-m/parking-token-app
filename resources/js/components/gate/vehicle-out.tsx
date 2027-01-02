import { NumberPlate, TicketCut } from '@/components/gate/number-plate';
import { Button } from '@/components/ui/button';
import { formatClock, formatMinutes, formatRupeesExact, formatTime } from '@/lib/format';
import { findById, gateTime, save, type Ticket } from '@/lib/gate';
import { useEffect, useState } from 'react';

const STATUS: Record<string, string> = {
    exited: 'has already left',
    closed_no_exit: 'was closed by the admin or a new entry',
    cancelled: 'was cancelled',
};

/** Take what is due and let the vehicle out. */
export function VehicleOut({
    ticket,
    timezone,
    onError,
    onDone,
    onBack,
}: {
    ticket: Ticket;
    timezone: string;
    onError: (error: unknown) => string;
    onDone: (message: string) => void;
    onBack: () => void;
}) {
    const [quote, setQuote] = useState(() => ({ ...ticket, at: gateTime() }));
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    // The driver may pay from the ticket page while standing here, and time goes on.
    useEffect(() => {
        if (busy) return;
        let stopped = false;
        const timer = setInterval(() => {
            findById(quote.visit.id)
                .then((ticket) => !stopped && setQuote({ ...ticket, at: gateTime() }))
                .catch(() => null);
        }, 10_000);
        return () => {
            stopped = true;
            clearInterval(timer);
        };
    }, [quote.visit.id, busy]);

    const letOut = async (method: 'cash' | 'upi') => {
        if (!quote.cost) return;
        const due = quote.cost.due ?? 0;
        setBusy(true);
        setError('');
        try {
            // The time of the amount on screen, so the fee saved is the fee that was asked for.
            const result = await save({
                type: 'exit',
                id: quote.visit.id,
                at: quote.at,
                payment_id: crypto.randomUUID(),
                method,
                fee: quote.cost.fee ?? 0,
                collected: due,
            });
            if (result?.status === 'rejected') return setError(result.message ?? 'This exit was not accepted.');
            const text = [
                `${quote.visit.plate} is out.`,
                due > 0 ? `${formatRupeesExact(due)} ${method === 'cash' ? 'cash' : 'by UPI'}.` : 'Nothing to take.',
                result === null && 'Kept on this phone; it will be sent when the connection is back.',
                result?.overpaid && `${formatRupeesExact(result.overpaid)} too much was paid. Give it back to the driver.`,
            ];
            onDone(text.filter(Boolean).join(' '));
        } catch (e) {
            setError(onError(e));
        } finally {
            setBusy(false);
        }
    };

    const { visit, cost } = quote;
    const due = cost?.due ?? 0;

    return (
        <div className="space-y-4">
            <section className="bg-card overflow-hidden rounded-3xl text-center shadow-lg">
                <div className="pt-5">
                    <NumberPlate plate={visit.plate} />
                </div>
                {cost ? (
                    <>
                        <dl className="grid grid-cols-3 px-3 py-4">
                            {[
                                ['In', formatClock(visit.entry_at, timezone)],
                                ['Out', formatClock(quote.at, timezone)],
                                ['Parked', formatMinutes(cost.minutes)],
                            ].map(([label, value]) => (
                                <div key={label}>
                                    <dt className="text-muted-foreground text-xs font-medium">{label}</dt>
                                    <dd className="font-bold">{value}</dd>
                                </div>
                            ))}
                        </dl>
                        <TicketCut />
                        <div className="px-5 pt-1 pb-5">
                            <p className="text-sm font-semibold">
                                {due > 0 ? 'Fee to collect' : cost.paid > 0 ? 'Paid online' : 'Nothing to collect'} · {visit.token_no}
                            </p>
                            <p className="text-6xl font-bold tabular-nums">{formatRupeesExact(due > 0 ? due : cost.paid)}</p>
                            <dl className="text-muted-foreground mt-3 space-y-1 text-sm">
                                {cost.lines.map((line) => (
                                    <div key={line.label} className="flex justify-between gap-4">
                                        <dt>{line.label}</dt>
                                        <dd className="tabular-nums">{formatRupeesExact(line.amount)}</dd>
                                    </div>
                                ))}
                                {cost.paid > 0 && due > 0 && (
                                    <div className="text-foreground flex justify-between gap-4 font-semibold">
                                        <dt>Already paid online</dt>
                                        <dd className="tabular-nums">−{formatRupeesExact(cost.paid)}</dd>
                                    </div>
                                )}
                            </dl>
                            {cost.fee === null && <p className="mt-2 text-sm">{visit.vehicle_type} has no rate. Ask your admin to add one.</p>}
                        </div>
                    </>
                ) : (
                    <p role="alert" className="p-5 text-sm font-semibold">
                        This vehicle {STATUS[visit.status] ?? 'is no longer inside'}. It came in {formatTime(visit.entry_at, timezone)}.
                    </p>
                )}
            </section>

            {error && (
                <p role="alert" className="text-destructive text-sm font-semibold">
                    {error}
                </p>
            )}
            {cost &&
                (due > 0 ? (
                    <div className="grid grid-cols-2 gap-3">
                        <Button className="h-16 rounded-2xl text-lg font-bold" disabled={busy} onClick={() => letOut('cash')}>
                            Paid cash
                        </Button>
                        <Button
                            className="bg-brand-iris hover:bg-brand-iris/90 h-16 rounded-2xl text-lg font-bold text-white"
                            disabled={busy}
                            onClick={() => letOut('upi')}
                        >
                            Paid UPI
                        </Button>
                    </div>
                ) : (
                    <Button className="h-16 w-full rounded-2xl text-lg font-bold" disabled={busy} onClick={() => letOut('cash')}>
                        Let out
                    </Button>
                ))}
            <Button variant="outline" className="h-13 w-full rounded-2xl text-base" disabled={busy} onClick={onBack}>
                Pick another vehicle
            </Button>
        </div>
    );
}
