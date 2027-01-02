import { AdminPage } from '@/components/admin-page';
import { FormField } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { type Attendant } from '@/types';
import { Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

export default function AttendantForm({ attendant, branches }: { attendant: Attendant | null; branches: { id: number; name: string }[] }) {
    const { data, setData, post, put, processing, errors } = useForm({
        name: attendant?.name ?? '',
        phone: attendant?.phone ?? '',
        lot_id: attendant?.lot_id?.toString() ?? (branches.length === 1 ? String(branches[0].id) : ''),
        pin: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (attendant) put(route('attendants.update', attendant.id));
        else post(route('attendants.store'));
    };

    const title = attendant ? `Edit ${attendant.name}` : 'Add attendant';

    return (
        <AdminPage
            title={title}
            breadcrumbs={[
                { title: 'Attendants', href: '/attendants' },
                { title, href: '#' },
            ]}
        >
            <PageHeader title={title} />

            {branches.length === 0 ? (
                <p className="text-sm">
                    Add a branch first.{' '}
                    <Link className="text-brand-iris dark:text-brand-mango underline" href={route('branches.create')}>
                        Add branch
                    </Link>
                </p>
            ) : (
                <form onSubmit={submit} className="bg-card grid max-w-xl gap-5 rounded-xl border p-5">
                    <FormField id="name" label="Name" error={errors.name}>
                        <Input id="name" required value={data.name} onChange={(e) => setData('name', e.target.value)} />
                    </FormField>
                    <FormField id="phone" label="Mobile number" hint="Used to sign in to the gate app" error={errors.phone}>
                        <Input
                            id="phone"
                            required
                            inputMode="numeric"
                            maxLength={10}
                            value={data.phone}
                            onChange={(e) => setData('phone', e.target.value.replace(/\D/g, ''))}
                        />
                    </FormField>
                    <FormField id="lot_id" label="Branch" error={errors.lot_id}>
                        <select
                            id="lot_id"
                            required
                            className="border-input bg-background h-10 rounded-md border px-3 text-sm"
                            value={data.lot_id}
                            onChange={(e) => setData('lot_id', e.target.value)}
                        >
                            <option value="">Pick a branch</option>
                            {branches.map((b) => (
                                <option key={b.id} value={b.id}>
                                    {b.name}
                                </option>
                            ))}
                        </select>
                    </FormField>
                    <FormField
                        id="pin"
                        label={attendant ? 'New PIN' : 'PIN'}
                        hint={attendant ? 'Leave empty to keep the current PIN' : '4 digits'}
                        error={errors.pin}
                    >
                        <Input
                            id="pin"
                            type="password"
                            inputMode="numeric"
                            autoComplete="new-password"
                            maxLength={4}
                            required={!attendant}
                            value={data.pin}
                            onChange={(e) => setData('pin', e.target.value.replace(/\D/g, ''))}
                        />
                    </FormField>
                    <div className="flex gap-2">
                        <Button type="submit" disabled={processing}>
                            {attendant ? 'Save attendant' : 'Add attendant'}
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={route('attendants.index')}>Cancel</Link>
                        </Button>
                    </div>
                </form>
            )}
        </AdminPage>
    );
}
