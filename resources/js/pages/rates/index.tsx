import { AdminPage } from '@/components/admin-page';
import { BranchPicker } from '@/components/branch-picker';
import { CopyRates } from '@/components/copy-rates';
import { FormField } from '@/components/form-field';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { RuleSummary } from '@/components/rule-summary';
import { TryStay, type Stay } from '@/components/try-stay';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { formatRupees } from '@/lib/format';
import { type VehicleTypeWithRate } from '@/types';
import { router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface Props {
    branches: { id: number; name: string }[];
    branch: { id: number; name: string };
    vehicleTypes: VehicleTypeWithRate[];
    stay: Stay | null;
}

function RateEditor({ type, onDone }: { type: VehicleTypeWithRate; onDone: () => void }) {
    const r = type.current_rate_rule;
    const { data, setData, post, processing, errors } = useForm({
        rule_type: r?.rule_type ?? 'hourly',
        first_minutes: String(r?.first_minutes ?? 60),
        first_fee: r?.first_fee ?? '',
        per_hour_fee: r?.per_hour_fee ?? '',
        daily_cap: r?.daily_cap ?? '',
        day_fee: r?.day_fee ?? '',
        grace_minutes: String(r?.grace_minutes ?? 0),
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('rate-rules.store', type.id), { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={submit} className="mt-4 grid gap-4 border-t pt-4">
            <fieldset className="flex gap-4 text-sm">
                <legend className="sr-only">Rate type</legend>
                {(['hourly', 'per_day'] as const).map((t) => (
                    <label key={t} className="flex items-center gap-2">
                        <input
                            type="radio"
                            name={`rule_type_${type.id}`}
                            className="accent-[var(--brand-teal)]"
                            checked={data.rule_type === t}
                            onChange={() => setData('rule_type', t)}
                        />
                        {t === 'hourly' ? 'Hourly' : 'Fixed per day'}
                    </label>
                ))}
            </fieldset>
            {data.rule_type === 'hourly' ? (
                <div className="grid gap-4 sm:grid-cols-4">
                    <FormField id={`fm${type.id}`} label="First period (min)" error={errors.first_minutes}>
                        <Input
                            id={`fm${type.id}`}
                            type="number"
                            min={15}
                            step={15}
                            value={data.first_minutes}
                            onChange={(e) => setData('first_minutes', e.target.value)}
                        />
                    </FormField>
                    <FormField id={`ff${type.id}`} label="First period fee (₹)" error={errors.first_fee}>
                        <Input
                            id={`ff${type.id}`}
                            type="number"
                            min={0}
                            value={data.first_fee}
                            onChange={(e) => setData('first_fee', e.target.value)}
                        />
                    </FormField>
                    <FormField id={`ph${type.id}`} label="Each extra hour (₹)" error={errors.per_hour_fee}>
                        <Input
                            id={`ph${type.id}`}
                            type="number"
                            min={0}
                            value={data.per_hour_fee}
                            onChange={(e) => setData('per_hour_fee', e.target.value)}
                        />
                    </FormField>
                    <FormField id={`dc${type.id}`} label="Daily cap (₹)" hint="Optional" error={errors.daily_cap}>
                        <Input
                            id={`dc${type.id}`}
                            type="number"
                            min={0}
                            value={data.daily_cap}
                            onChange={(e) => setData('daily_cap', e.target.value)}
                        />
                    </FormField>
                </div>
            ) : (
                <div className="grid gap-4 sm:grid-cols-4">
                    <FormField id={`df${type.id}`} label="Fee per day (₹)" error={errors.day_fee}>
                        <Input id={`df${type.id}`} type="number" min={0} value={data.day_fee} onChange={(e) => setData('day_fee', e.target.value)} />
                    </FormField>
                </div>
            )}
            <div className="grid gap-4 sm:grid-cols-4">
                <FormField id={`gm${type.id}`} label="Free minutes" hint="Grace period" error={errors.grace_minutes}>
                    <Input
                        id={`gm${type.id}`}
                        type="number"
                        min={0}
                        value={data.grace_minutes}
                        onChange={(e) => setData('grace_minutes', e.target.value)}
                    />
                </FormField>
            </div>
            <p className="text-muted-foreground text-xs">
                The new rate applies to vehicles that come in from now on. Cars already inside keep the old rate.
            </p>
            <div className="flex gap-2">
                <Button type="submit" disabled={processing}>
                    Save rate
                </Button>
                <Button type="button" variant="outline" onClick={onDone}>
                    Cancel
                </Button>
            </div>
        </form>
    );
}

function RenameForm({ type, onDone }: { type: VehicleTypeWithRate; onDone: () => void }) {
    const { data, setData, patch, processing, errors } = useForm({ name: type.name });

    return (
        <form
            className="flex flex-wrap items-end gap-2"
            onSubmit={(e) => {
                e.preventDefault();
                patch(route('vehicle-types.rename', type.id), { preserveScroll: true, onSuccess: onDone });
            }}
        >
            <FormField id={`name${type.id}`} label="Name" error={errors.name}>
                <Input id={`name${type.id}`} autoFocus maxLength={40} value={data.name} onChange={(e) => setData('name', e.target.value)} />
            </FormField>
            <Button type="submit" disabled={processing || !data.name.trim()}>
                Save name
            </Button>
            <Button type="button" variant="outline" onClick={onDone}>
                Cancel
            </Button>
        </form>
    );
}

export default function RatesIndex({ branches, branch, vehicleTypes, stay }: Props) {
    const [editing, setEditing] = useState<number | null>(null);
    const [renaming, setRenaming] = useState<number | null>(null);
    const [confirming, setConfirming] = useState<VehicleTypeWithRate | null>(null);
    const [busy, setBusy] = useState(false);
    const [orderError, setOrderError] = useState<string>();
    const typeForm = useForm({ name: '' });

    const visit = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };

    const move = (index: number, by: 1 | -1) => {
        const order = vehicleTypes.map((t) => t.id);
        [order[index], order[index + by]] = [order[index + by], order[index]];
        setOrderError(undefined);
        router.put(route('vehicle-types.reorder', branch.id), { order }, { ...visit, onError: (errors) => setOrderError(errors.order) });
    };

    const setActive = (t: VehicleTypeWithRate, active: boolean) =>
        router.patch(route('vehicle-types.active', t.id), { active }, { ...visit, onSuccess: () => setConfirming(null) });

    return (
        <AdminPage title="Rates" breadcrumbs={[{ title: 'Rates', href: '/rates' }]}>
            <PageHeader
                title={`Rates at ${branch.name}`}
                description="Set what each vehicle type pays at this branch."
                actions={
                    <>
                        <BranchPicker branches={branches} value={branch.id} allowAll={false} routeName="rates.index" />
                        {branches.length > 1 && <CopyRates branch={branch} branches={branches} onCopied={() => setEditing(null)} />}
                    </>
                }
            />

            {vehicleTypes.length > 0 && <TryStay key={branch.id} branchId={branch.id} stay={stay} />}

            <InputError message={orderError} />
            <div className="grid gap-4">
                {vehicleTypes.map((t, i) => (
                    <section key={t.id} className="bg-card rounded-xl border p-4">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                {renaming === t.id ? (
                                    <RenameForm type={t} onDone={() => setRenaming(null)} />
                                ) : (
                                    <h2 className="font-semibold">
                                        {t.name}
                                        {!t.active && <span className="text-muted-foreground font-normal"> · switched off</span>}
                                    </h2>
                                )}
                                <RuleSummary type={t} />
                            </div>
                            <div className="flex flex-wrap items-center gap-1">
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    aria-label={`Move ${t.name} up`}
                                    disabled={busy || i === 0}
                                    onClick={() => move(i, -1)}
                                >
                                    <ArrowUp />
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    aria-label={`Move ${t.name} down`}
                                    disabled={busy || i === vehicleTypes.length - 1}
                                    onClick={() => move(i, 1)}
                                >
                                    <ArrowDown />
                                </Button>
                                {renaming !== t.id && (
                                    <Button variant="ghost" size="sm" onClick={() => setRenaming(t.id)}>
                                        Rename
                                    </Button>
                                )}
                                <Button variant="ghost" size="sm" disabled={busy} onClick={() => (t.active ? setConfirming(t) : setActive(t, true))}>
                                    {t.active ? 'Switch off' : 'Switch on'}
                                </Button>
                                {editing !== t.id && (
                                    <Button variant="outline" size="sm" onClick={() => setEditing(t.id)}>
                                        {t.current_rate_rule ? 'Change rate' : 'Set rate'}
                                    </Button>
                                )}
                            </div>
                        </div>
                        {t.preview.length > 0 && editing !== t.id && (
                            <dl className="mt-3 flex flex-wrap gap-2 text-xs">
                                {t.preview.map((p) => (
                                    <div key={p.minutes} className="bg-muted rounded-md px-2.5 py-1.5">
                                        <dt className="text-muted-foreground inline">{p.label}: </dt>
                                        <dd className="inline font-medium tabular-nums">{formatRupees(p.fee)}</dd>
                                    </div>
                                ))}
                            </dl>
                        )}
                        {editing === t.id && <RateEditor type={t} onDone={() => setEditing(null)} />}
                    </section>
                ))}
            </div>

            <form
                className="flex max-w-md items-end gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    typeForm.post(route('vehicle-types.store', branch.id), { preserveScroll: true, onSuccess: () => typeForm.reset() });
                }}
            >
                <FormField id="new_type" label="Add a vehicle type" error={typeForm.errors.name}>
                    <Input
                        id="new_type"
                        placeholder="e.g. Mini truck"
                        value={typeForm.data.name}
                        onChange={(e) => typeForm.setData('name', e.target.value)}
                    />
                </FormField>
                <Button type="submit" variant="secondary" disabled={typeForm.processing || !typeForm.data.name}>
                    Add
                </Button>
            </form>

            <Dialog open={!!confirming} onOpenChange={(open) => !open && setConfirming(null)}>
                <DialogContent>
                    <DialogTitle>Switch off {confirming?.name}?</DialogTitle>
                    <DialogDescription>
                        The gate app won't offer it for new entries at {branch.name}. Vehicles already inside can still leave and pay at their rate,
                        and past visits stay as they are.
                    </DialogDescription>
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button variant="outline">Keep on</Button>
                        </DialogClose>
                        <Button variant="destructive" disabled={busy} onClick={() => confirming && setActive(confirming, false)}>
                            Switch off
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AdminPage>
    );
}
