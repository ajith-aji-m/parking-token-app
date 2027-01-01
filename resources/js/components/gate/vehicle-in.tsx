import { CameraBox } from '@/components/gate/camera-box';
import { VehicleIcon } from '@/components/gate/vehicle-icon';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatTime } from '@/lib/format';
import { findByPlate, GateError, gateTime, keepTicket, nextToken, save, ticketLink, type GateConfig, type Issued, type Ticket } from '@/lib/gate';
import { plateScanner } from '@/lib/plate';
import { cn } from '@/lib/utils';
import { useRef, useState, type FormEvent } from 'react';

/** Scan or type the plate, choose the vehicle and let it in. */
export function VehicleIn({
    config,
    onError,
    onIssued,
    onExit,
}: {
    config: GateConfig;
    onError: (error: unknown) => string;
    onIssued: (ticket: Issued) => void;
    onExit: (ticket: Ticket) => void;
}) {
    const { branch, vehicle_types: types } = config;
    const [plate, setPlate] = useState('');
    const [scanned, setScanned] = useState(false);
    const [typeId, setTypeId] = useState<number | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [inside, setInside] = useState<Ticket | null>(null);
    const scanner = useRef(plateScanner());

    const change = (value: string, fromCamera = false) => {
        setPlate(value.toUpperCase());
        setScanned(fromCamera);
        setInside(null);
        setError('');
    };

    const scan = async (picture: HTMLCanvasElement) => {
        const read = await scanner.current(picture);
        if (!read) return false;
        scanner.current = plateScanner();
        change(read, true);
        return true;
    };

    const submit = async (e: FormEvent | null, anyway = false) => {
        e?.preventDefault();
        const type = types.find((t) => t.id === typeId);
        if (plate.replace(/[^A-Z0-9]/g, '').length < 4) return setError('Scan or type the full plate first.');
        if (!type) return setError('Choose the kind of vehicle.');
        setBusy(true);
        setError('');
        try {
            if (!anyway) {
                // A second entry closes the first with no charge, so ask before doing that.
                const open = await findByPlate(plate).catch((e) => {
                    if (e instanceof GateError && (e.status === 404 || e.status === 0)) return null;
                    throw e;
                });
                if (open) return setInside(open);
            }
            const id = crypto.randomUUID();
            const token = nextToken(branch.token_prefix);
            const at = gateTime();
            const link = await ticketLink(branch, id);
            const result = await save({ type: 'entry', id, at, lot_id: branch.id, plate, vehicle_type_id: type.id, token_no: token });
            if (result?.status === 'rejected') return setError(result.message ?? 'This entry was not accepted.');
            const ticket = {
                plate: result?.visit?.plate ?? plate,
                token: result?.visit?.token_no ?? token,
                type: type.name,
                at,
                link,
                saved: result !== null,
            };
            keepTicket(ticket);
            onIssued(ticket);
        } catch (e) {
            setError(onError(e));
        } finally {
            setBusy(false);
        }
    };

    return (
        <form onSubmit={submit} className="space-y-4">
            <CameraBox label="Tap to scan the plate" hint="Hold the plate inside the corners" onFrame={scan} />

            <div className="space-y-2">
                <label htmlFor="plate-in" className="text-sm font-semibold">
                    {scanned ? 'Number plate · check it and fix any letter' : 'Number plate'}
                </label>
                <Input
                    id="plate-in"
                    value={plate}
                    onChange={(e) => change(e.target.value)}
                    maxLength={20}
                    autoComplete="off"
                    autoCapitalize="characters"
                    spellCheck={false}
                    placeholder="TN 01 AB 1234"
                    className="bg-card border-foreground h-15 rounded-2xl border-2 text-center font-mono text-2xl font-bold md:text-2xl"
                />
            </div>

            <fieldset>
                <legend className="sr-only">Vehicle</legend>
                <div className="grid grid-cols-4 gap-2">
                    {types.map((t) => (
                        <button
                            key={t.id}
                            type="button"
                            aria-pressed={typeId === t.id}
                            onClick={() => {
                                setTypeId(t.id);
                                setError('');
                            }}
                            className={cn(
                                'bg-card focus-visible:ring-ring flex h-17 flex-col items-center justify-center gap-1 rounded-2xl border-2 px-1 text-sm font-semibold outline-none focus-visible:ring-2',
                                typeId === t.id && 'border-brand-teal bg-brand-teal text-white',
                            )}
                        >
                            <VehicleIcon name={t.name} className="size-6" />
                            <span className="max-w-full truncate">{t.name}</span>
                        </button>
                    ))}
                </div>
                {types.length === 0 && <p className="text-sm">This branch has no vehicle types. Ask your admin to add them.</p>}
            </fieldset>

            {error && (
                <p role="alert" className="text-destructive text-sm font-semibold">
                    {error}
                </p>
            )}

            {inside ? (
                <section role="alert" className="border-destructive bg-card space-y-3 rounded-2xl border-2 p-4">
                    <p className="text-sm">
                        <strong>{inside.visit.plate} is already inside</strong> since {formatTime(inside.visit.entry_at, branch.timezone)}, token{' '}
                        {inside.visit.token_no}. A new entry closes that ticket with no charge.
                    </p>
                    <div className="grid grid-cols-2 gap-2">
                        <Button type="button" className="h-12" onClick={() => onExit(inside)}>
                            Go to exit
                        </Button>
                        <Button type="button" variant="outline" className="h-12" disabled={busy} onClick={() => submit(null, true)}>
                            Make a new entry
                        </Button>
                    </div>
                </section>
            ) : (
                <Button className="h-15 w-full rounded-2xl text-lg font-bold" disabled={busy}>
                    {busy ? 'Saving…' : 'Confirm entry'}
                </Button>
            )}
        </form>
    );
}
