import { CameraBox } from '@/components/gate/camera-box';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatClock, formatMinutes, formatRupeesExact } from '@/lib/format';
import { findById, GateError, searchInside, type InsideVisit, type Ticket } from '@/lib/gate';
import { cn } from '@/lib/utils';
import { useEffect, useState } from 'react';

type Detector = { detect: (source: ImageBitmap) => Promise<{ rawValue: string }[]> };
// Built in to Chrome on Android. Other browsers search by plate or token.
const QrReader = (window as { BarcodeDetector?: new (options: { formats: string[] }) => Detector }).BarcodeDetector;

/** Find the vehicle that leaves: by its QR, or from the list. */
export function VehicleList({
    timezone,
    onError,
    onPick,
}: {
    timezone: string;
    onError: (error: unknown) => string;
    onPick: (ticket: Ticket) => void;
}) {
    const [search, setSearch] = useState('');
    const [rows, setRows] = useState<InsideVisit[] | null>(null);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [camera, setCamera] = useState(false);
    const [qr] = useState(() => (QrReader ? new QrReader({ formats: ['qr_code'] }) : null));

    useEffect(() => {
        let stopped = false;
        const timer = setTimeout(
            () =>
                searchInside(search.trim())
                    .then((found) => {
                        if (stopped) return;
                        setRows(found);
                        setError('');
                    })
                    .catch((e) => !stopped && setError(onError(e))),
            search ? 250 : 0,
        );
        return () => {
            stopped = true;
            clearTimeout(timer);
        };
    }, [search, onError]);

    const open = async (id: string) => {
        setBusy(true);
        setError('');
        try {
            onPick(await findById(id));
        } catch (e) {
            setError(e instanceof GateError && e.status === 404 ? 'This ticket is not from this branch.' : onError(e));
        } finally {
            setBusy(false);
        }
    };

    const scan = async (picture: ImageBitmap) => {
        const [code] = await qr!.detect(picture);
        picture.close();
        if (!code) return { done: false };
        const id = code.rawValue.match(/\/t\/([0-9a-f-]{36})(?:\?|$)/i)?.[1];
        if (id) await open(id);
        else setError('This QR is not a parking ticket.');
        return { done: true };
    };

    return (
        <div className="space-y-3">
            {qr && <CameraBox on={camera} setOn={setCamera} label="Tap to scan the ticket QR" hint="Point at the QR" onFrame={scan} />}
            <label htmlFor="search" className="block text-sm font-semibold">
                {qr ? 'Or search by plate or token' : 'Search by plate or token'}
            </label>
            <Input
                id="search"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                maxLength={32}
                autoComplete="off"
                spellCheck={false}
                placeholder="Last digits are enough, like 1234"
                className="bg-card h-14 rounded-2xl border-2 px-4 text-lg md:text-lg"
            />
            {error && (
                <p role="alert" className="text-destructive text-sm font-semibold">
                    {error}
                </p>
            )}
            {!rows && !error && <p className="text-muted-foreground py-4 text-center text-sm">Loading…</p>}
            {rows?.length === 0 && (
                <div className="text-muted-foreground space-y-3 py-4 text-center text-sm">
                    <p>{search ? 'No vehicle inside matches that.' : 'No vehicles inside.'}</p>
                    {search && <Button onClick={() => setSearch('')}>Clear search</Button>}
                </div>
            )}
            <ul className="space-y-2.5">
                {rows?.map((v) => (
                    <li key={v.id}>
                        <button
                            type="button"
                            disabled={busy}
                            onClick={() => open(v.id)}
                            className="bg-card focus-visible:ring-ring flex min-h-18 w-full items-center gap-3 rounded-2xl px-4 py-3 text-left shadow-sm outline-none focus-visible:ring-2"
                        >
                            <span
                                aria-hidden="true"
                                className={cn('w-1.5 self-stretch rounded-full', v.long_stay ? 'bg-destructive' : 'bg-primary')}
                            />
                            <span className="min-w-0 flex-1">
                                <span className="block font-mono text-lg font-bold">{v.plate}</span>
                                <span className="text-muted-foreground block truncate text-sm">
                                    {v.token_no} · {v.vehicle_type} · in {formatClock(v.entry_at, timezone)}
                                </span>
                            </span>
                            <span className="text-right">
                                <span className="block font-bold tabular-nums">{v.fee === null ? 'No rate' : formatRupeesExact(v.fee)}</span>
                                <span className="text-muted-foreground block text-xs">{formatMinutes(v.minutes)}</span>
                            </span>
                        </button>
                    </li>
                ))}
            </ul>
            {rows?.length === 20 && <p className="text-muted-foreground text-center text-sm">The 20 longest stays. Search to find the others.</p>}
        </div>
    );
}
