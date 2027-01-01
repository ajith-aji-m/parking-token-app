import { AdminPage } from '@/components/admin-page';
import { BranchPicker } from '@/components/branch-picker';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { formatRupees, formatTime } from '@/lib/format';
import { type Attendant, type Paginated } from '@/types';
import { Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';

interface Props {
    attendants: Paginated<Attendant>;
    branches: { id: number; name: string }[];
    filters: { branch: number | null; search: string };
}

export default function AttendantsIndex({ attendants, branches, filters }: Props) {
    const [search, setSearch] = useState(filters.search);
    const [confirmingId, setConfirmingId] = useState<number | null>(null);
    const [error, setError] = useState<string>();
    const [busy, setBusy] = useState(false);

    // Looked up by id so the dialog shows a shift that started after the page loaded.
    const confirming = attendants.data.find((a) => a.id === confirmingId);
    const openShift = confirming?.open_shift;

    const confirm = (id: number | null) => {
        setError(undefined);
        setConfirmingId(id);
    };

    const toggle = (a: Attendant, endShift = false) =>
        router.patch(route('attendants.toggle', a.id), endShift ? { end_shift: true } : {}, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onSuccess: () => confirm(null),
            onError: (errors) => setError(errors.shift),
            onFinish: () => setBusy(false),
        });

    return (
        <AdminPage title="Attendants" breadcrumbs={[{ title: 'Attendants', href: '/attendants' }]}>
            <PageHeader
                title="Attendants"
                description="Gate staff sign in on the mobile app with their phone number and PIN."
                actions={
                    <>
                        <Button variant="outline" asChild>
                            <Link href={route('attendants.activity', filters.branch ? { branch: filters.branch } : {})}>Activity report</Link>
                        </Button>
                        <Button asChild>
                            <Link href={route('attendants.create')}>
                                <Plus /> Add attendant
                            </Link>
                        </Button>
                    </>
                }
            />

            <div className="flex flex-wrap items-center gap-3">
                <BranchPicker branches={branches} value={filters.branch} routeName="attendants.index" />
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get(
                            route('attendants.index'),
                            { ...(filters.branch ? { branch: filters.branch } : {}), ...(search ? { search } : {}) },
                            { preserveState: true, replace: true },
                        );
                    }}
                >
                    <Input
                        type="search"
                        placeholder="Search name or phone"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        aria-label="Search attendants"
                    />
                </form>
            </div>

            <div className="bg-card overflow-x-auto rounded-xl border">
                <table className="w-full text-sm">
                    <thead className="text-muted-foreground border-b text-left">
                        <tr>
                            <th className="px-4 py-3 font-medium">Name</th>
                            <th className="px-4 py-3 font-medium">Phone</th>
                            <th className="px-4 py-3 font-medium">Branch</th>
                            <th className="px-4 py-3 font-medium">Sign-in</th>
                            <th className="px-4 py-3" />
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {attendants.data.length === 0 && (
                            <tr>
                                <td colSpan={5} className="text-muted-foreground px-4 py-8 text-center">
                                    No attendants yet.
                                </td>
                            </tr>
                        )}
                        {attendants.data.map((a) => (
                            <tr key={a.id} className={a.active ? '' : 'text-muted-foreground'}>
                                <td className="px-4 py-3 font-medium">{a.name}</td>
                                <td className="px-4 py-3 tabular-nums">{a.phone}</td>
                                <td className="px-4 py-3">{a.lot?.name ?? 'No branch'}</td>
                                <td className="px-4 py-3">{a.active ? 'On' : 'Switched off'}</td>
                                <td className="px-4 py-3 text-right whitespace-nowrap">
                                    <Button variant="link" asChild>
                                        <Link href={route('attendants.edit', a.id)}>Edit</Link>
                                    </Button>
                                    {a.active ? (
                                        <Button variant="ghost" size="sm" onClick={() => confirm(a.id)}>
                                            Switch off
                                        </Button>
                                    ) : (
                                        <Button variant="ghost" size="sm" disabled={busy} onClick={() => toggle(a)}>
                                            Switch on
                                        </Button>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <Pagination page={attendants} />

            <Dialog open={!!confirming} onOpenChange={(open) => !open && confirm(null)}>
                <DialogContent>
                    <DialogTitle>Switch off {confirming?.name}?</DialogTitle>
                    <DialogDescription>
                        They won't be able to sign in to the gate app until you switch them on again. Their past entries stay as they are.
                    </DialogDescription>
                    {openShift && (
                        <div className="bg-muted rounded-lg border p-3 text-sm">
                            <p className="font-medium">Their shift is still open</p>
                            <p className="text-muted-foreground mt-1">
                                It started {formatTime(openShift.started_at)} and has {formatRupees(openShift.cash_so_far)} in cash so far. To switch
                                them off you must also end the shift. Collect the cash from them.
                            </p>
                        </div>
                    )}
                    <InputError message={error} />
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button variant="outline">Keep on</Button>
                        </DialogClose>
                        <Button variant="destructive" disabled={busy} onClick={() => confirming && toggle(confirming, !!openShift)}>
                            {openShift ? 'End shift and switch off' : 'Switch off'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AdminPage>
    );
}
