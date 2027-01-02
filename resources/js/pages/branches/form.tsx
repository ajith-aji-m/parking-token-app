import { AdminPage } from '@/components/admin-page';
import { FormField } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { type Branch } from '@/types';
import { Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

export default function BranchForm({ branch }: { branch: Branch | null }) {
    const { data, setData, post, put, processing, errors } = useForm({
        name: branch?.name ?? '',
        address: branch?.address ?? '',
        capacity: branch?.capacity?.toString() ?? '',
        token_prefix: branch?.token_prefix ?? 'A',
        open_ticket_hours: branch?.open_ticket_hours?.toString() ?? '12',
        auto_print: branch?.auto_print ?? false,
        upi_id: branch?.upi_id ?? '',
        active: branch?.active ?? true,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (branch) put(route('branches.update', branch.id));
        else post(route('branches.store'));
    };

    const title = branch ? `Edit ${branch.name}` : 'Add branch';

    return (
        <AdminPage
            title={title}
            breadcrumbs={[
                { title: 'Branches', href: '/branches' },
                { title, href: '#' },
            ]}
        >
            <PageHeader title={title} description="A branch is one parking spot, such as a railway station lot." />

            <form onSubmit={submit} className="bg-card grid max-w-2xl gap-5 rounded-xl border p-5">
                <FormField id="name" label="Branch name" error={errors.name}>
                    <Input
                        id="name"
                        required
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        placeholder="e.g. Central Station Lot"
                    />
                </FormField>
                <FormField id="address" label="Address" error={errors.address}>
                    <Input id="address" value={data.address} onChange={(e) => setData('address', e.target.value)} />
                </FormField>
                <div className="grid gap-5 sm:grid-cols-3">
                    <FormField id="capacity" label="Capacity" hint="Total vehicles it holds" error={errors.capacity}>
                        <Input
                            id="capacity"
                            type="number"
                            min={1}
                            inputMode="numeric"
                            value={data.capacity}
                            onChange={(e) => setData('capacity', e.target.value)}
                        />
                    </FormField>
                    <FormField id="token_prefix" label="Token prefix" hint="Starts every token, e.g. A-0142" error={errors.token_prefix}>
                        <Input
                            id="token_prefix"
                            required
                            maxLength={4}
                            value={data.token_prefix}
                            onChange={(e) => setData('token_prefix', e.target.value.toUpperCase())}
                        />
                    </FormField>
                    <FormField
                        id="open_ticket_hours"
                        label="Long-stay alert (hours)"
                        hint="Flags open tickets past this"
                        error={errors.open_ticket_hours}
                    >
                        <Input
                            id="open_ticket_hours"
                            type="number"
                            min={1}
                            required
                            value={data.open_ticket_hours}
                            onChange={(e) => setData('open_ticket_hours', e.target.value)}
                        />
                    </FormField>
                </div>
                <FormField id="upi_id" label="UPI ID for the exit QR" hint="Optional. Drivers can pay by GPay at the gate." error={errors.upi_id}>
                    <Input id="upi_id" value={data.upi_id} onChange={(e) => setData('upi_id', e.target.value)} placeholder="name@okaxis" />
                </FormField>
                <div className="flex flex-wrap gap-6 text-sm">
                    <label className="flex items-center gap-2">
                        <input
                            type="checkbox"
                            className="size-4 accent-[var(--brand-iris)]"
                            checked={data.auto_print}
                            onChange={(e) => setData('auto_print', e.target.checked)}
                        />
                        Print the token slip automatically
                    </label>
                    <label className="flex items-center gap-2">
                        <input
                            type="checkbox"
                            className="size-4 accent-[var(--brand-iris)]"
                            checked={data.active}
                            onChange={(e) => setData('active', e.target.checked)}
                        />
                        Branch is open
                    </label>
                </div>
                <div className="flex gap-2">
                    <Button type="submit" disabled={processing}>
                        {branch ? 'Save branch' : 'Add branch'}
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={route('branches.index')}>Cancel</Link>
                    </Button>
                </div>
            </form>
        </AdminPage>
    );
}
