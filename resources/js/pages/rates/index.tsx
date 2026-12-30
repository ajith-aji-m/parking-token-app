import { AdminPage } from '@/components/admin-page';
import { BranchPicker } from '@/components/branch-picker';
import { FormField } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatRupees } from '@/lib/format';
import { type VehicleTypeWithRate } from '@/types';
import { useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

interface Props {
    branches: { id: number; name: string }[];
    branch: { id: number; name: string };
    vehicleTypes: VehicleTypeWithRate[];
}

function RuleSummary({ type }: { type: VehicleTypeWithRate }) {
    const r = type.current_rate_rule;
    if (!r) return <p className="text-muted-foreground text-sm">No rate set yet. Attendants can't price an exit until you add one.</p>;
    if (r.rule_type === 'per_day') return <p className="text-sm">{formatRupees(r.day_fee)} per day</p>;

    return (
        <p className="text-sm">
            {formatRupees(r.first_fee)} for the first {r.first_minutes / 60} h, then {formatRupees(r.per_hour_fee)} an hour
            {r.daily_cap ? `, up to ${formatRupees(r.daily_cap)} a day` : ''}
            {r.grace_minutes ? ` · ${r.grace_minutes} min free` : ''}
        </p>
    );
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

export default function RatesIndex({ branches, branch, vehicleTypes }: Props) {
    const [editing, setEditing] = useState<number | null>(null);
    const typeForm = useForm({ name: '' });

    return (
        <AdminPage title="Rates" breadcrumbs={[{ title: 'Rates', href: '/rates' }]}>
            <PageHeader
                title={`Rates at ${branch.name}`}
                description="Set what each vehicle type pays at this branch."
                actions={<BranchPicker branches={branches} value={branch.id} allowAll={false} routeName="rates.index" />}
            />

            <div className="grid gap-4">
                {vehicleTypes.map((t) => (
                    <section key={t.id} className="bg-card rounded-xl border p-4">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 className="font-semibold">{t.name}</h2>
                                <RuleSummary type={t} />
                            </div>
                            {editing !== t.id && (
                                <Button variant="outline" size="sm" onClick={() => setEditing(t.id)}>
                                    {t.current_rate_rule ? 'Change rate' : 'Set rate'}
                                </Button>
                            )}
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
        </AdminPage>
    );
}
