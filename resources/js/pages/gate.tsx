import { FormField } from '@/components/form-field';
import { GateHome, type Screen } from '@/components/gate/gate-home';
import { CarLoader, GateSplash } from '@/components/gate/gate-splash';
import { ShiftPanel } from '@/components/gate/shift-panel';
import { TokenTicket } from '@/components/gate/token-ticket';
import { VehicleIn } from '@/components/gate/vehicle-in';
import { VehicleList } from '@/components/gate/vehicle-list';
import { VehicleOut } from '@/components/gate/vehicle-out';
import { ParkingMark } from '@/components/parking-mark';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useAppearance } from '@/hooks/use-appearance';
import { createEcho } from '@/lib/echo';
import { formatRupeesExact } from '@/lib/format';
import {
    clearSession,
    GateError,
    getConfig,
    getHome,
    getSession,
    getShift,
    lastTicket,
    sendWaiting,
    signIn,
    signOut,
    startShift,
    unsentCount,
    type GateConfig,
    type Home,
    type Issued,
    type Session,
    type Shift,
    type Ticket,
} from '@/lib/gate';
import { preparePlates } from '@/lib/plate';
import { cn } from '@/lib/utils';
import { Head } from '@inertiajs/react';
import { ChevronLeft, LoaderCircle, Moon, Sun, SunMoon } from 'lucide-react';
import { useCallback, useEffect, useState, type FormEvent } from 'react';

const HEADINGS: Record<Screen, string> = { home: 'Gate home', entry: 'New entry', token: 'Token', exit: 'Vehicle exit', shift: 'My shift' };
const COLOURS = {
    light: { label: 'Day', icon: Sun, next: 'dark' },
    dark: { label: 'Night', icon: Moon, next: 'system' },
    system: { label: 'Auto', icon: SunMoon, next: 'light' },
} as const;

const HEADER_BUTTON =
    'flex size-12 shrink-0 flex-col items-center justify-center rounded-2xl bg-white/15 outline-none focus-visible:ring-2 focus-visible:ring-white';

function SignIn({ notice, onSignIn }: { notice: string; onSignIn: (session: Session) => void }) {
    const [phone, setPhone] = useState('');
    const [pin, setPin] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setError('');
        try {
            onSignIn(await signIn(phone.trim(), pin));
        } catch (e) {
            setPin('');
            setError((e as Error).message);
            setBusy(false);
        }
    };

    return (
        <form onSubmit={submit} className="bg-card pt-view space-y-5 rounded-3xl p-5 shadow-lg">
            <h1 className="text-lg font-semibold">Attendant sign in</h1>
            {notice && (
                <p role="status" className="bg-muted rounded-lg p-3 text-sm">
                    {notice}
                </p>
            )}
            <FormField id="phone" label="Mobile number">
                <Input
                    id="phone"
                    type="tel"
                    inputMode="numeric"
                    autoComplete="username"
                    required
                    maxLength={10}
                    value={phone}
                    onChange={(e) => setPhone(e.target.value)}
                    className="h-12 text-lg md:text-lg"
                />
            </FormField>
            <FormField id="pin" label="PIN" hint="The 4 digits your admin gave you.">
                {/* Masked text, not a password field: gate phones are shared, so the browser must not offer to save the PIN. */}
                <Input
                    id="pin"
                    type="text"
                    inputMode="numeric"
                    autoComplete="off"
                    required
                    maxLength={4}
                    value={pin}
                    onChange={(e) => setPin(e.target.value)}
                    className="h-12 text-lg [-webkit-text-security:disc] md:text-lg"
                />
            </FormField>
            {error && (
                <p role="alert" className="text-destructive text-sm">
                    {error}
                </p>
            )}
            <Button size="lg" className="w-full" disabled={busy}>
                {busy ? 'Signing in…' : 'Sign in'}
            </Button>
        </form>
    );
}

function StartShift({ last, onStart, onError }: { last: Shift | null; onStart: (shift: Shift) => void; onError: (error: unknown) => string }) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const difference = Number(last?.difference ?? 0);

    return (
        <section className="bg-card pt-view space-y-4 rounded-3xl p-5 shadow-lg">
            {last && (
                <p role="status" className="bg-muted rounded-lg p-3 text-sm">
                    Shift ended. Hand over {formatRupeesExact(last.cash_handed_over ?? 0)}.{' '}
                    {difference === 0
                        ? 'It matches.'
                        : `That is ${formatRupeesExact(Math.abs(difference))} ${difference < 0 ? 'less' : 'more'} than expected.`}
                </p>
            )}
            <h1 className="text-lg font-semibold">{last ? 'Start another shift' : 'Start your shift'}</h1>
            <p className="text-muted-foreground text-sm">The money you take is counted from now until you end the shift.</p>
            {error && (
                <p role="alert" className="text-destructive text-sm">
                    {error}
                </p>
            )}
            <Button
                size="lg"
                className="w-full"
                disabled={busy}
                onClick={() => {
                    setBusy(true);
                    setError('');
                    startShift()
                        .then(onStart)
                        .catch((e) => {
                            setError(onError(e));
                            setBusy(false);
                        });
                }}
            >
                Start shift
            </Button>
        </section>
    );
}

/** The gate in a browser, for attendants. Everything goes through the gate API. */
export default function Gate() {
    const [session, setSession] = useState(getSession);
    const [config, setConfig] = useState<GateConfig | null>(null);
    const [shift, setShift] = useState<Shift | null>(null);
    const [screen, setScreen] = useState<Screen>('home');
    const [home, setHome] = useState<Home | null>(null);
    const [online, setOnline] = useState(true);
    const [issued, setIssued] = useState<Issued | null>(lastTicket);
    const [leaving, setLeaving] = useState<Ticket | null>(null);
    const [toast, setToast] = useState('');
    const { appearance, updateAppearance } = useAppearance();
    const [unsent, setUnsent] = useState(unsentCount);
    const [notice, setNotice] = useState('');
    const [problem, setProblem] = useState('');

    /** The message to show. A sign-in that no longer works goes back to the sign-in form; unsent rows stay. */
    const onError = useCallback((error: unknown) => {
        if (error instanceof GateError && (error.status === 401 || error.status === 403)) {
            clearSession();
            setSession(null);
            setConfig(null);
            setNotice(error.status === 403 ? error.message : 'You were signed out. Sign in again.');
        }
        return error instanceof Error ? error.message : 'Something went wrong. Try again.';
    }, []);

    const load = useCallback(() => {
        setProblem('');
        Promise.all([getConfig(), getShift()])
            .then(([config, shift]) => {
                setConfig(config);
                setShift(shift);
                setUnsent(unsentCount());
            })
            .catch((e) => setProblem(onError(e)));
    }, [onError]);

    useEffect(() => {
        if (session) load();
    }, [session, load]);

    useEffect(() => {
        if (!session || !unsent) return;
        const send = () =>
            sendWaiting()
                .then((results) => {
                    const refused = results.filter((r) => r.status === 'rejected');
                    if (refused.length) setProblem(`Not accepted: ${refused.map((r) => r.message).join(' ')} Tell your admin.`);
                })
                .catch((e) => e instanceof GateError && e.status >= 400 && e.status < 500 && onError(e))
                .finally(() => setUnsent(unsentCount()));
        const timer = setInterval(send, 15_000);
        window.addEventListener('online', send);
        return () => {
            clearInterval(timer);
            window.removeEventListener('online', send);
        };
    }, [session, unsent, onError]);

    const working = Boolean(session && shift && !shift.ended_at);

    // Fresh numbers each time the first screen opens, and every 20 seconds while it is open.
    useEffect(() => {
        if (!working || screen !== 'home') return;
        let stopped = false;
        const refresh = () =>
            Promise.all([getHome(), getShift()])
                .then(([home, shift]) => {
                    if (stopped) return;
                    setHome(home);
                    setShift(shift);
                    setOnline(true);
                })
                .catch((e) => {
                    if (stopped) return;
                    if (e instanceof GateError && e.status === 0) setOnline(false);
                    else onError(e);
                });
        refresh();
        const timer = setInterval(refresh, 20_000);
        return () => {
            stopped = true;
            clearInterval(timer);
        };
    }, [working, screen, unsent, onError]);

    // So the first scan doesn't have to wait for the download.
    useEffect(() => {
        if (working) preparePlates().catch(() => null);
    }, [working]);

    // Long enough to read; a message about money to give back stays until it is closed.
    useEffect(() => {
        if (!toast || toast.includes('Give it back')) return;
        const timer = setTimeout(() => setToast(''), 5000);
        return () => clearTimeout(timer);
    }, [toast]);

    const go = (to: Screen) => {
        setScreen(to);
        setLeaving(null);
        setUnsent(unsentCount());
        window.scrollTo(0, 0);
    };

    // So the admin sees who is at the gate.
    useEffect(() => {
        if (!session) return;
        const echo = createEcho({ authEndpoint: '/api/broadcasting/auth', auth: { headers: { Authorization: `Bearer ${session.token}` } } });
        echo?.join(`branch.${session.attendant.lot_id}`);
        return () => echo?.disconnect();
    }, [session]);

    const leave = async () => {
        try {
            if (unsentCount()) await sendWaiting();
            if (unsentCount()) throw new GateError(0, 'Some vehicles are not sent yet. Wait for the connection before you sign out.');
            await signOut();
            setSession(null);
            setConfig(null);
            setHome(null);
            setIssued(null);
            setScreen('home');
            setNotice('');
        } catch (e) {
            setProblem(onError(e));
        }
    };

    const ended = shift?.ended_at ? shift : null;
    const colours = COLOURS[appearance];
    const atHome = working && config && screen === 'home';
    const showSwitch = working && config && (screen === 'entry' || (screen === 'exit' && !leaving));

    return (
        <>
            <Head title="Gate" />
            <GateSplash />
            <div className="bg-background min-h-svh">
                <header className={cn('bg-sidebar rounded-b-3xl text-white transition-colors duration-200', atHome ? 'pb-14' : 'pb-1')}>
                    <div className="mx-auto flex max-w-md items-center gap-2.5 px-4 py-4">
                        {working && config && screen !== 'home' && (
                            <button type="button" onClick={() => go('home')} aria-label="Back to gate home" className={HEADER_BUTTON}>
                                <ChevronLeft aria-hidden="true" className="size-6" />
                            </button>
                        )}
                        {(!working || !config || screen === 'home') && <ParkingMark className="size-11" />}
                        <div className="min-w-0 flex-1">
                            {session && (
                                <p className="text-brand-mango truncate text-sm font-medium">
                                    {[config?.branch.name, session.attendant.name].filter(Boolean).join(' · ')}
                                </p>
                            )}
                            <p className="truncate text-xl font-bold">{working && config ? HEADINGS[screen] : 'Parking gate'}</p>
                        </div>
                        {working && (
                            <span
                                role="status"
                                className="flex items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-1.5 text-xs font-semibold whitespace-nowrap"
                            >
                                {unsent && online ? (
                                    <LoaderCircle aria-hidden="true" className="size-3.5 motion-safe:animate-spin" />
                                ) : (
                                    <span
                                        aria-hidden="true"
                                        className={cn('size-2 rounded-full', online && !unsent ? 'bg-green-500' : 'bg-orange-400')}
                                    />
                                )}
                                {unsent ? `${unsent} to send` : online ? 'Synced' : 'Offline'}
                            </span>
                        )}
                        <button
                            type="button"
                            onClick={() => updateAppearance(colours.next)}
                            aria-label={`Colours: ${colours.label}. Tap to change.`}
                            className={HEADER_BUTTON}
                        >
                            <colours.icon aria-hidden="true" className="size-5" />
                            <span className="text-[11px] font-semibold">{colours.label}</span>
                        </button>
                    </div>
                    {showSwitch && (
                        <div className="mx-auto max-w-md px-4 pb-3">
                            <div role="group" aria-label="Gate mode" className="relative grid grid-cols-2 rounded-2xl bg-white/15 p-1">
                                <span
                                    aria-hidden="true"
                                    className={cn(
                                        'bg-primary absolute inset-y-1 left-1 w-[calc(50%-0.25rem)] rounded-xl motion-safe:transition-transform motion-safe:duration-200 motion-safe:ease-[var(--ease-out-strong)]',
                                        screen === 'exit' && 'translate-x-full',
                                    )}
                                />
                                {(['entry', 'exit'] as const).map((to) => (
                                    <button
                                        key={to}
                                        type="button"
                                        aria-pressed={screen === to}
                                        onClick={() => screen !== to && go(to)}
                                        className="relative h-11 rounded-xl text-base font-bold outline-none focus-visible:ring-2 focus-visible:ring-white"
                                    >
                                        {to === 'entry' ? 'Entry' : 'Exit'}
                                    </button>
                                ))}
                            </div>
                        </div>
                    )}
                </header>

                <main className="mx-auto max-w-md space-y-4 p-4">
                    {session && unsent > 0 && (
                        <p role="status" className="bg-card pt-drop rounded-lg border p-3 text-sm">
                            {unsent} not sent yet. Keep this page open; it tries again by itself.
                        </p>
                    )}
                    {problem && (
                        <p role="alert" className="text-destructive bg-card pt-drop rounded-lg border p-3 text-sm">
                            {problem}
                        </p>
                    )}

                    {!window.isSecureContext ? (
                        <p className="bg-card rounded-xl border p-5 text-sm">This page needs a secure address. Open it with https://.</p>
                    ) : !session ? (
                        <SignIn
                            notice={notice}
                            onSignIn={(s) => {
                                setProblem('');
                                setSession(s);
                            }}
                        />
                    ) : !config ? (
                        problem ? (
                            <Button size="lg" className="w-full" onClick={load}>
                                Try again
                            </Button>
                        ) : (
                            <div className="text-muted-foreground flex justify-center p-6">
                                <CarLoader label="Getting your gate ready" />
                            </div>
                        )
                    ) : !shift || ended ? (
                        <StartShift
                            last={ended}
                            onError={onError}
                            onStart={(s) => {
                                setShift(s);
                                setScreen('home');
                            }}
                        />
                    ) : (
                        <div key={screen + (leaving ? '-pay' : '')} className="pt-view">
                            {screen === 'home' && (
                                <GateHome home={home} shift={shift} timezone={config.branch.timezone} hasTicket={issued !== null} go={go} />
                            )}
                            {screen === 'entry' && (
                                <VehicleIn
                                    config={config}
                                    onError={onError}
                                    onIssued={(ticket) => {
                                        setIssued(ticket);
                                        go('token');
                                    }}
                                    onExit={(ticket) => {
                                        go('exit');
                                        setLeaving(ticket);
                                    }}
                                />
                            )}
                            {screen === 'token' && issued && (
                                <TokenTicket ticket={issued} timezone={config.branch.timezone} onDone={() => go('home')} />
                            )}
                            {screen === 'exit' &&
                                (leaving ? (
                                    <VehicleOut
                                        ticket={leaving}
                                        timezone={config.branch.timezone}
                                        onError={onError}
                                        onDone={(message) => {
                                            go('home');
                                            setToast(message);
                                        }}
                                        onBack={() => setLeaving(null)}
                                    />
                                ) : (
                                    <VehicleList timezone={config.branch.timezone} onError={onError} onPick={setLeaving} />
                                ))}
                            {screen === 'shift' && (
                                <ShiftPanel shift={shift} timezone={config.branch.timezone} onError={onError} onChange={setShift} />
                            )}
                        </div>
                    )}
                    {session && (!working || screen === 'shift' || !config) && (
                        <Button variant="ghost" className="h-12 w-full" onClick={leave}>
                            Sign out
                        </Button>
                    )}
                </main>

                {toast && (
                    <div className="pointer-events-none fixed inset-x-0 bottom-0 p-4">
                        <div
                            role="status"
                            className="bg-foreground text-background pt-toast pointer-events-auto mx-auto flex max-w-md items-center gap-3 rounded-2xl px-4 py-3 text-sm font-semibold shadow-lg"
                        >
                            <span className="flex-1">{toast}</span>
                            <button type="button" onClick={() => setToast('')} className="min-h-10 px-2 underline">
                                OK
                            </button>
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}
