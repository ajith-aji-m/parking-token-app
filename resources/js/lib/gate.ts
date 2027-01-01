/** The attendant page's link to the gate API (docs/API.md), the same one the Android app will use. */

export type Attendant = { id: number; name: string; phone: string; lot_id: number };
export type Session = { token: string; attendant: Attendant };
export type GateConfig = {
    branch: { id: number; name: string; timezone: string; token_prefix: string | null; ticket_key: string; ticket_url: string };
    vehicle_types: { id: number; name: string }[];
    server_time: string;
};
export type Ticket = {
    visit: { id: string; plate: string; token_no: string; vehicle_type: string; status: string; entry_at: string };
    cost: { minutes: number; fee: number | null; paid: number; due: number | null; lines: { label: string; amount: number }[] } | null;
};
export type Home = {
    capacity: number | null;
    open_ticket_hours: number;
    inside: number;
    long_stays: number;
    recent: { id: string; plate: string; token_no: string; kind: 'in' | 'out'; vehicle_type: string; fee: string | null; at: string }[];
};
export type InsideVisit = {
    id: string;
    plate: string;
    token_no: string;
    entry_at: string;
    vehicle_type: string;
    minutes: number;
    fee: number | null;
    long_stay: boolean;
};
/** A ticket this phone gave out, to show it again. */
export type Issued = { plate: string; token: string; type: string; at: string; link: string; saved: boolean };
export type Shift = {
    id: number;
    started_at: string;
    ended_at: string | null;
    cash_expected: string;
    upi_total: string;
    cash_handed_over: string | null;
    difference: string | null;
};
export type EntryRow = { type: 'entry'; id: string; at: string; lot_id: number; plate: string; vehicle_type_id: number; token_no: string };
export type ExitRow = { type: 'exit'; id: string; at: string; payment_id: string; method: 'cash' | 'upi'; fee: number; collected: number };
export type RowResult = {
    id: string;
    status: 'applied' | 'duplicate' | 'retry' | 'rejected';
    message?: string;
    visit?: { token_no: string; plate: string; fee: string | null };
    overpaid?: number;
};
type Row = EntryRow | ExitRow;

/** `status` is 0 when the server could not be reached. */
export class GateError extends Error {
    constructor(
        public status: number,
        message: string,
    ) {
        super(message);
    }
}

const read = <T>(key: string): T | null => JSON.parse(localStorage.getItem(`gate.${key}`) ?? 'null');
const write = (key: string, value: unknown) => localStorage.setItem(`gate.${key}`, JSON.stringify(value));

export const getSession = () => read<Session>('session');
export const clearSession = () => ['session', 'last'].forEach((key) => localStorage.removeItem(`gate.${key}`));

export const lastTicket = () => read<Issued>('last');
export const keepTicket = (ticket: Issued) => write('last', ticket);

async function call<T>(path: string, body?: unknown, method = body === undefined ? 'GET' : 'POST'): Promise<T> {
    let response: Response;
    try {
        response = await fetch(`/api/${path}`, {
            method,
            credentials: 'omit',
            headers: {
                Accept: 'application/json',
                ...(body !== undefined && { 'Content-Type': 'application/json' }),
                ...(getSession() && { Authorization: `Bearer ${getSession()!.token}` }),
            },
            body: body === undefined ? undefined : JSON.stringify(body),
            signal: AbortSignal.timeout(15_000),
        });
    } catch {
        throw new GateError(0, 'No connection. Check your internet and try again.');
    }
    const data = response.status === 204 ? null : await response.json().catch(() => null);
    if (!response.ok) throw new GateError(response.status, data?.message ?? 'Something went wrong. Try again.');
    return data as T;
}

function deviceId(): string {
    const id = read<string>('device') ?? crypto.randomUUID();
    write('device', id);
    return id;
}

export async function signIn(phone: string, pin: string): Promise<Session> {
    const session = await call<Session>('login', { phone, pin, device_id: deviceId() });
    write('session', session);
    return session;
}

export async function signOut() {
    await call('logout', undefined, 'POST');
    clearSession();
}

/** How far this phone's clock is behind the server's, so saved times are right. */
let clockOffset = 0;
export const gateTime = () => new Date(Date.now() + clockOffset).toISOString();

export async function getConfig(): Promise<GateConfig> {
    const config = await call<GateConfig>('config');
    clockOffset = Date.parse(config.server_time) - Date.now();
    return config;
}

export const getHome = () => call<Home>('home');
export const searchInside = (search: string) =>
    call<{ visits: InsideVisit[] }>(`visits/inside?search=${encodeURIComponent(search)}`).then((r) => r.visits);
export const findByPlate = (plate: string) => call<Ticket>(`visits/lookup?plate=${encodeURIComponent(plate)}`);
export const findById = (id: string) => call<Ticket>(`visits/lookup?id=${id}`);

export const getShift = () => call<{ shift: Shift | null }>('shift').then((r) => r.shift);
export const startShift = () => call<{ shift: Shift }>('shifts', undefined, 'POST').then((r) => r.shift);
export const endShift = (id: number, cash: string) => call<{ shift: Shift }>(`shifts/${id}/end`, { cash_handed_over: cash }).then((r) => r.shift);

/** Each phone has its own letters in its token numbers, so two phones never give out the same one. */
export function nextToken(prefix: string | null): string {
    const next = (read<number>('tokens') ?? 0) + 1;
    write('tokens', next);
    return `${prefix || 'T'}-${deviceId().slice(0, 3).toUpperCase()}${next}`.slice(0, 16);
}

/** The signed link in a ticket's QR. Made here, so a ticket can be shown before it is saved. */
export async function ticketLink(branch: GateConfig['branch'], visitId: string): Promise<string> {
    const text = new TextEncoder();
    const key = await crypto.subtle.importKey('raw', text.encode(branch.ticket_key), { name: 'HMAC', hash: 'SHA-256' }, false, ['sign']);
    const hash = new Uint8Array(await crypto.subtle.sign('HMAC', key, text.encode(visitId.toLowerCase())));
    const signature = Array.from(hash.slice(0, 8), (b) => b.toString(16).padStart(2, '0')).join('');
    return `${branch.ticket_url}/${visitId}?s=${signature}`;
}

/**
 * Entries and exits wait here until the server has them, also if the page is closed.
 * Each keeps its ids, so sending one again never saves it twice.
 */
type Waiting = { by: number; row: Row };
const waiting = () => read<Waiting[]>('unsent') ?? [];
const mine = () => waiting().filter((w) => w.by === getSession()?.attendant.id);
export const unsentCount = () => mine().length;

let sending: Promise<RowResult[]> | null = null;

/** Send everything that waits. Only one request runs at a time, so rows stay in order. */
export function sendWaiting(): Promise<RowResult[]> {
    sending ??= (async () => {
        const batch = mine().slice(0, 200);
        if (!batch.length) return [];
        const { results } = await call<{ results: RowResult[] }>('sync', { rows: batch.map((w) => w.row) });
        const done = new Set(batch.filter((_, i) => results[i].status !== 'retry').map((w) => `${w.row.type}${w.row.id}`));
        write(
            'unsent',
            waiting().filter((w) => !done.has(`${w.row.type}${w.row.id}`)),
        );
        return results;
    })().finally(() => (sending = null));
    return sending;
}

/** Keep a row and try to send it. Null means it is kept and will be sent later. */
export async function save(row: Row): Promise<RowResult | null> {
    write('unsent', [...waiting(), { by: getSession()!.attendant.id, row }]);
    try {
        if (sending) await sending.catch(() => null); // a request that left before this row was added
        const result = (await sendWaiting()).filter((r) => r.id === row.id).at(-1);
        return !result || result.status === 'retry' ? null : result;
    } catch (error) {
        if (error instanceof GateError && (error.status === 0 || error.status === 429 || error.status >= 500)) return null;
        throw error;
    }
}
