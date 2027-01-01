import { AdminPage } from '@/components/admin-page';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { PlateLink } from '@/components/plate-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatTime } from '@/lib/format';
import { type Paginated, type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

type Log = {
    id: number;
    action: string;
    user: string | null;
    subject: string | null;
    visit_id: string | null;
    change: { field: string | null; old: string | null; new: string | null } | null;
    reason: string | null;
    created_at: string;
};

interface Props {
    logs: Paginated<Log>;
    users: { id: number; name: string }[];
    actions: Record<string, string>;
    filters: { user: number | null; action: string | null; from: string | null; to: string | null };
}

const selectClass =
    'border-input bg-background focus-visible:ring-ring h-9 max-w-full rounded-md border px-3 text-sm shadow-xs focus-visible:ring-2 focus-visible:outline-none';

function Change({ change }: { change: NonNullable<Log['change']> }) {
    return (
        <div>
            {change.field && <span className="text-muted-foreground">{change.field}: </span>}
            {change.old !== null && (
                <>
                    <span className="text-muted-foreground">{change.old || 'empty'}</span> →{' '}
                </>
            )}
            {change.new || 'empty'}
        </div>
    );
}

export default function AuditIndex({ logs, users, actions, filters }: Props) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [form, setForm] = useState({
        user: filters.user ? String(filters.user) : '',
        action: filters.action ?? '',
        from: filters.from ?? '',
        to: filters.to ?? '',
    });
    const set = (field: keyof typeof form) => (e: { target: { value: string } }) => setForm({ ...form, [field]: e.target.value });
    const filtered = Object.values(filters).some((v) => v !== null);

    const apply: FormEventHandler = (e) => {
        e.preventDefault();
        const query = Object.fromEntries(Object.entries(form).filter(([, v]) => v !== ''));
        router.get(route('audit.index'), query, { preserveState: 'errors', replace: true });
    };

    return (
        <AdminPage title="Audit log" breadcrumbs={[{ title: 'Audit log', href: '/audit' }]}>
            <PageHeader title="Audit log" description="Who changed what, and when. Nothing here can be edited." />

            <form onSubmit={apply} className="bg-card flex flex-wrap items-end gap-3 rounded-xl border p-4">
                <div className="grid gap-1.5">
                    <Label htmlFor="from">From</Label>
                    <Input id="from" type="date" value={form.from} max={form.to || undefined} onChange={set('from')} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="to">To</Label>
                    <Input id="to" type="date" value={form.to} min={form.from || undefined} onChange={set('to')} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="user">Who</Label>
                    <select id="user" className={selectClass} value={form.user} onChange={set('user')}>
                        <option value="">Anyone</option>
                        {users.map((u) => (
                            <option key={u.id} value={u.id}>
                                {u.name}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="grid min-w-0 gap-1.5">
                    <Label htmlFor="action">What</Label>
                    <select id="action" className={selectClass} value={form.action} onChange={set('action')}>
                        <option value="">Anything</option>
                        {Object.entries(actions).map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                </div>
                <Button type="submit">Show</Button>
                {filtered && (
                    <Button type="button" variant="ghost" onClick={() => router.get(route('audit.index'))}>
                        Clear
                    </Button>
                )}
                <div className="basis-full empty:hidden">
                    <InputError message={errors.to ?? errors.from ?? errors.user ?? errors.action} />
                </div>
            </form>

            <div className="bg-card overflow-x-auto rounded-xl border">
                <table className="w-full text-sm">
                    <thead className="text-muted-foreground border-b text-left">
                        <tr>
                            <th className="px-4 py-3 font-medium">When</th>
                            <th className="px-4 py-3 font-medium">Who</th>
                            <th className="px-4 py-3 font-medium">What</th>
                            <th className="px-4 py-3 font-medium">Change</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {logs.data.length === 0 && (
                            <tr>
                                <td colSpan={4} className="text-muted-foreground px-4 py-8 text-center">
                                    {filtered ? 'Nothing matches these filters.' : 'No changes yet.'}
                                </td>
                            </tr>
                        )}
                        {logs.data.map((l) => (
                            <tr key={l.id} className="align-top">
                                <td className="px-4 py-3 whitespace-nowrap tabular-nums">{formatTime(l.created_at)}</td>
                                <td className="px-4 py-3 whitespace-nowrap">{l.user ?? 'Unknown'}</td>
                                <td className="px-4 py-3">
                                    <div className="font-medium">{l.action}</div>
                                    {l.subject && (
                                        <div className="text-muted-foreground text-xs">
                                            {l.visit_id ? <PlateLink id={l.visit_id} plate={l.subject} /> : l.subject}
                                        </div>
                                    )}
                                </td>
                                <td className="px-4 py-3">
                                    {l.change && <Change change={l.change} />}
                                    {l.reason && <div className="text-muted-foreground text-xs">Reason: {l.reason}</div>}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <Pagination page={logs} />
        </AdminPage>
    );
}
