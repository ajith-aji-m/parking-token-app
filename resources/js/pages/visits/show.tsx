import { AdminPage } from '@/components/admin-page';
import { PageHeader } from '@/components/page-header';
import { VisitActions } from '@/components/visit-actions';
import { formatMinutes, formatRupees, formatTime } from '@/lib/format';
import { paymentMethodLabels, visitStatusLabels, type PaymentMethod, type VisitStatus } from '@/lib/visits';
import { usePoll } from '@inertiajs/react';
import { type ReactNode } from 'react';

interface Props {
    visit: {
        id: string;
        plate: string;
        plate_raw: string | null;
        token_no: string;
        entry_at: string;
        exit_at: string | null;
        closed_at: string | null;
        close_reason: string | null;
        minutes: number | null;
        fee: string | null;
        status: VisitStatus;
        vehicle_type: string;
        entry_user: string | null;
        exit_user: string | null;
        closed_by: string | null;
    };
    ticketUrl: string;
    branch: { id: number; name: string; timezone: string };
    costSoFar: { minutes: number; fee: number | null; paid: number; due: number | null; lines: { label: string; amount: number }[] } | null;
    payments: { id: string; amount: string; method: PaymentMethod; ref_no: string | null; paid_at: string; user: string | null }[];
    audit: {
        id: number;
        action: string;
        field: string | null;
        old_value: string | null;
        new_value: string | null;
        reason: string | null;
        created_at: string;
        user: string | null;
    }[];
}

const actionLabels: Record<string, string> = {
    'visit.closed_no_exit': 'Closed with no charge',
    'visit.cancelled': 'Cancelled',
    'visit.exit_after_close': 'Exit arrived after the ticket was closed',
    'visit.fee_mismatch': 'Phone showed a different fee',
    'visit.plate_corrected': 'Plate corrected',
};
const valueLabel = (value: string | null) => (value === null ? 'none' : (visitStatusLabels[value as VisitStatus] ?? value));

function Detail({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-muted-foreground text-xs">{label}</dt>
            <dd className="mt-0.5 text-sm font-medium">{children}</dd>
        </div>
    );
}

function Panel({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="bg-card rounded-xl border">
            <h2 className="border-b px-4 py-3 text-sm font-semibold">{title}</h2>
            {children}
        </section>
    );
}

export default function VisitShow({ visit, branch, ticketUrl, costSoFar, payments, audit }: Props) {
    usePoll(60_000, { only: ['costSoFar', 'payments'] }, { autoStart: costSoFar !== null });
    const paid = payments.reduce((sum, p) => sum + Number(p.amount), 0);
    const overpaid = visit.status === 'inside' ? 0 : paid - Number(visit.fee ?? 0);
    const time = (iso: string) => formatTime(iso, branch.timezone);

    return (
        <AdminPage
            title={visit.plate}
            breadcrumbs={[
                { title: 'History', href: '/visits/history' },
                { title: visit.plate, href: `/visits/${visit.id}` },
            ]}
        >
            <PageHeader
                title={visit.plate}
                description={[visit.vehicle_type, branch.name, `Token ${visit.token_no}`].join(' · ')}
                actions={<VisitActions visit={visit} />}
            />

            <Panel title="Visit">
                <dl className="grid grid-cols-2 gap-4 p-4 md:grid-cols-4">
                    <Detail label="Status">{visitStatusLabels[visit.status]}</Detail>
                    <Detail label="Time in">{time(visit.entry_at)}</Detail>
                    <Detail label="Let in by">{visit.entry_user ?? 'Unknown'}</Detail>
                    {visit.plate_raw && <Detail label="Read by the camera">{visit.plate_raw}</Detail>}
                    <Detail label="Driver's view">
                        <a href={ticketUrl} target="_blank" rel="noreferrer" className="underline">
                            Open ticket page
                        </a>
                    </Detail>
                    {visit.exit_at && (
                        <>
                            <Detail label="Time out">{time(visit.exit_at)}</Detail>
                            <Detail label="Let out by">{visit.exit_user ?? 'Unknown'}</Detail>
                        </>
                    )}
                    {visit.minutes !== null && <Detail label="Stay">{formatMinutes(visit.minutes)}</Detail>}
                    {visit.fee !== null && <Detail label="Fee">{formatRupees(visit.fee)}</Detail>}
                    {visit.closed_at && (
                        <>
                            <Detail label="Closed at">{time(visit.closed_at)}</Detail>
                            <Detail label="Closed by">{visit.closed_by ?? 'Unknown'}</Detail>
                            <Detail label="Reason">{visit.close_reason ?? 'None given'}</Detail>
                        </>
                    )}
                </dl>
            </Panel>

            {costSoFar && (
                <Panel title="If it left now">
                    <div className="p-4 text-sm">
                        <p className="text-muted-foreground">
                            Inside for {formatMinutes(costSoFar.minutes)}. This is only a calculation: nothing is charged or saved.
                        </p>
                        {costSoFar.fee === null ? (
                            <p className="mt-3">No rate was set for {visit.vehicle_type} when it came in, so it would leave with no charge.</p>
                        ) : (
                            <dl className="mt-3 max-w-sm">
                                {costSoFar.lines.map((line) => (
                                    <div key={line.label} className="flex justify-between gap-4 py-1">
                                        <dt>{line.label}</dt>
                                        <dd className="tabular-nums">{formatRupees(line.amount)}</dd>
                                    </div>
                                ))}
                                <div className="mt-1 flex justify-between gap-4 border-t pt-2 font-semibold">
                                    <dt>Fee now</dt>
                                    <dd className="tabular-nums">{formatRupees(costSoFar.fee)}</dd>
                                </div>
                                {costSoFar.paid > 0 && (
                                    <>
                                        <div className="flex justify-between gap-4 py-1">
                                            <dt>Already paid</dt>
                                            <dd className="tabular-nums">{formatRupees(costSoFar.paid)}</dd>
                                        </div>
                                        <div className="flex justify-between gap-4 font-semibold">
                                            <dt>Left to pay</dt>
                                            <dd className="tabular-nums">{formatRupees(costSoFar.due ?? 0)}</dd>
                                        </div>
                                    </>
                                )}
                            </dl>
                        )}
                    </div>
                </Panel>
            )}

            <div className="grid gap-5 lg:grid-cols-2">
                <Panel title="Payments">
                    {payments.length === 0 ? (
                        <p className="text-muted-foreground px-4 py-6 text-sm">No payments for this visit.</p>
                    ) : (
                        <ul className="divide-y">
                            {payments.map((p) => (
                                <li key={p.id} className="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                                    <div>
                                        <div className="font-medium">{paymentMethodLabels[p.method]}</div>
                                        <div className="text-muted-foreground text-xs">
                                            {[time(p.paid_at), p.user, p.ref_no && `Ref ${p.ref_no}`].filter(Boolean).join(' · ')}
                                        </div>
                                    </div>
                                    <div className="font-semibold tabular-nums">{formatRupees(p.amount)}</div>
                                </li>
                            ))}
                        </ul>
                    )}
                    {overpaid > 0.005 && (
                        <p role="status" className="border-t px-4 py-3 text-sm">
                            {formatRupees(overpaid)} more than the fee was paid. Give it back to the driver; online payments are refunded in Razorpay.
                        </p>
                    )}
                </Panel>

                <Panel title="Changes">
                    {audit.length === 0 ? (
                        <p className="text-muted-foreground px-4 py-6 text-sm">Nothing on this visit has been changed.</p>
                    ) : (
                        <ul className="divide-y">
                            {audit.map((a) => (
                                <li key={a.id} className="px-4 py-3 text-sm">
                                    <div className="font-medium">{actionLabels[a.action] ?? a.action}</div>
                                    {a.field && (
                                        <div>
                                            {valueLabel(a.old_value)} → {valueLabel(a.new_value)}
                                        </div>
                                    )}
                                    {a.reason && <div>Reason: {a.reason}</div>}
                                    <div className="text-muted-foreground text-xs">
                                        {time(a.created_at)} · {a.user ?? 'Unknown'}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
            </div>
        </AdminPage>
    );
}
