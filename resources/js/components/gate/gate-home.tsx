import { VehicleIcon } from '@/components/gate/vehicle-icon';
import { formatClock, formatRupeesExact } from '@/lib/format';
import { type Home, type Shift } from '@/lib/gate';
import { cn } from '@/lib/utils';
import { ArrowRight, Clock, Plus, Search, Ticket, TicketX } from 'lucide-react';

export type Screen = 'home' | 'entry' | 'token' | 'exit' | 'shift';

const SLOTS = 20;

/** How full the branch is, the two big buttons and the last vehicles. */
export function GateHome({
    home,
    shift,
    timezone,
    hasTicket,
    go,
}: {
    home: Home | null;
    shift: Shift;
    timezone: string;
    hasTicket: boolean;
    go: (screen: Screen) => void;
}) {
    const inside = home?.inside ?? 0;
    const capacity = home?.capacity ?? null;
    const tiles = [
        { label: 'Search', icon: Search, screen: 'exit' },
        { label: 'Last token', icon: Ticket, screen: 'token', off: !hasTicket },
        { label: 'Lost token', icon: TicketX, screen: 'exit' },
        { label: 'My shift', icon: Clock, screen: 'shift' },
    ] as const;

    return (
        <div className="-mt-12 space-y-4">
            <section className="bg-card rounded-3xl p-4 shadow-lg">
                <p className="text-muted-foreground text-sm font-medium">{capacity === null ? 'Vehicles inside' : 'Spaces free now'}</p>
                <p className="text-4xl font-bold tabular-nums">
                    {!home ? '–' : capacity === null ? inside : Math.max(0, capacity - inside)}
                    {capacity !== null && <span className="text-muted-foreground text-base font-medium"> of {capacity}</span>}
                </p>
                {capacity !== null && (
                    <div aria-hidden="true" className="my-3 grid grid-cols-20 gap-1">
                        {Array.from({ length: SLOTS }, (_, i) => (
                            <span
                                key={i}
                                className={cn('h-3.5 rounded', i < Math.ceil((inside / capacity) * SLOTS) ? 'bg-primary' : 'bg-secondary')}
                            />
                        ))}
                    </div>
                )}
                <p className="text-muted-foreground flex justify-between text-sm">
                    <span>
                        <strong className="text-foreground tabular-nums">{home ? inside : '–'}</strong> inside
                    </span>
                    <span>
                        Your shift{' '}
                        <strong className="text-foreground tabular-nums">
                            {formatRupeesExact(Number(shift.cash_expected) + Number(shift.upi_total))}
                        </strong>
                    </span>
                </p>
            </section>

            <div className="grid grid-cols-2 gap-3">
                <BigButton label="Entry" icon={Plus} className="bg-primary text-primary-foreground" onClick={() => go('entry')} />
                <BigButton label="Exit" icon={ArrowRight} className="bg-brand-iris text-white" onClick={() => go('exit')} />
            </div>

            <div className="grid grid-cols-4 gap-2">
                {tiles.map(({ label, icon: Icon, screen, ...tile }) => (
                    <button
                        key={label}
                        type="button"
                        disabled={'off' in tile && tile.off}
                        onClick={() => go(screen)}
                        className="focus-visible:ring-ring flex flex-col items-center gap-1.5 rounded-2xl text-xs font-semibold outline-none focus-visible:ring-2 disabled:opacity-40"
                    >
                        <span className="bg-accent text-accent-foreground flex size-13 items-center justify-center rounded-2xl">
                            <Icon aria-hidden="true" className="size-6" />
                        </span>
                        {label}
                    </button>
                ))}
            </div>

            {home && home.long_stays > 0 && (
                <button
                    type="button"
                    onClick={() => go('exit')}
                    className="bg-primary/20 flex w-full items-center gap-3 rounded-2xl px-4 py-3 text-left text-sm font-semibold"
                >
                    <span aria-hidden="true" className="bg-primary size-2.5 rounded-full" />
                    <span className="flex-1">
                        {home.long_stays} {home.long_stays === 1 ? 'vehicle' : 'vehicles'} parked over {home.open_ticket_hours} hours
                    </span>
                    View
                </button>
            )}

            {home && home.recent.length > 0 && (
                <section className="space-y-2">
                    <h2 className="font-semibold">Recent at this branch</h2>
                    <ul className="bg-card divide-y rounded-2xl px-4 shadow-sm">
                        {home.recent.map((v) => (
                            <li key={v.kind + v.id} className="flex items-center gap-3 py-2.5">
                                <span
                                    className={cn(
                                        'flex size-10 items-center justify-center rounded-xl text-xs font-bold',
                                        v.kind === 'in' ? 'bg-accent text-accent-foreground' : 'bg-primary/20',
                                    )}
                                >
                                    {v.kind === 'in' ? 'IN' : 'OUT'}
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="block font-mono font-bold">{v.plate}</span>
                                    <span className="text-muted-foreground flex items-center gap-1 truncate text-xs">
                                        <VehicleIcon name={v.vehicle_type} className="size-3.5" />
                                        {v.vehicle_type} · {v.kind === 'in' ? `token ${v.token_no}` : `fee ${formatRupeesExact(v.fee ?? 0)}`}
                                    </span>
                                </span>
                                <span className="text-muted-foreground text-xs font-semibold">{formatClock(v.at, timezone)}</span>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </div>
    );
}

function BigButton({ label, icon: Icon, className, onClick }: { label: string; icon: typeof Plus; className: string; onClick: () => void }) {
    return (
        <button
            type="button"
            onClick={onClick}
            className={cn(
                'focus-visible:ring-ring flex h-28 flex-col justify-between rounded-3xl p-4 text-left shadow-md outline-none focus-visible:ring-4 motion-safe:transition-transform motion-safe:active:scale-97',
                className,
            )}
        >
            <span className="flex size-10 items-center justify-center rounded-full bg-white/25">
                <Icon aria-hidden="true" className="size-6" />
            </span>
            <span className="text-2xl font-bold">{label}</span>
        </button>
    );
}
