import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatRupees } from '@/lib/format';
import { router } from '@inertiajs/react';
import { useState } from 'react';

export interface Stay {
    hours: number;
    minutes: number;
    label: string;
    fees: { id: number; name: string; fee: number | null }[];
}

/** Type a stay and see what each vehicle type pays. The server works out the fees. */
export function TryStay({ branchId, stay }: { branchId: number; stay: Stay | null }) {
    const [hours, setHours] = useState(stay ? String(stay.hours) : '');
    const [minutes, setMinutes] = useState(stay ? String(stay.minutes) : '');
    const [busy, setBusy] = useState(false);

    return (
        <section aria-labelledby="try-stay" className="bg-card rounded-xl border p-4">
            <h2 id="try-stay" className="font-semibold">
                Try a stay
            </h2>
            <p className="text-muted-foreground text-sm">See what a vehicle coming in now would pay at the saved rates.</p>
            <form
                className="mt-3 flex flex-wrap items-end gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    router.get(
                        route('rates.index'),
                        { branch: branchId, hours: hours || 0, minutes: minutes || 0 },
                        {
                            only: ['stay'],
                            preserveState: true,
                            preserveScroll: true,
                            replace: true,
                            onStart: () => setBusy(true),
                            onFinish: () => setBusy(false),
                        },
                    );
                }}
            >
                <FormField id="stay_hours" label="Hours">
                    <Input
                        id="stay_hours"
                        type="number"
                        className="w-24"
                        min={0}
                        max={720}
                        placeholder="0"
                        value={hours}
                        onChange={(e) => setHours(e.target.value)}
                    />
                </FormField>
                <FormField id="stay_minutes" label="Minutes">
                    <Input
                        id="stay_minutes"
                        type="number"
                        className="w-24"
                        min={0}
                        max={59}
                        placeholder="0"
                        value={minutes}
                        onChange={(e) => setMinutes(e.target.value)}
                    />
                </FormField>
                <Button type="submit" variant="secondary" disabled={busy || (!hours && !minutes)}>
                    Show fee
                </Button>
            </form>
            <div aria-live="polite">
                {stay && (
                    <div className="mt-4 text-sm">
                        <p className="text-muted-foreground">Fee for {stay.label}</p>
                        {stay.fees.length === 0 && <p className="mt-1">No vehicle types are switched on.</p>}
                        <dl className="mt-2 flex flex-wrap gap-2">
                            {stay.fees.map((f) => (
                                <div key={f.id} className="bg-muted rounded-md px-3 py-2">
                                    <dt className="text-muted-foreground text-xs">{f.name}</dt>
                                    <dd className="font-semibold tabular-nums">{f.fee === null ? 'No rate set' : formatRupees(f.fee)}</dd>
                                </div>
                            ))}
                        </dl>
                    </div>
                )}
            </div>
        </section>
    );
}
