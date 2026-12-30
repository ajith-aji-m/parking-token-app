import { FormField } from '@/components/form-field';
import HeadingSmall from '@/components/heading-small';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type BreadcrumbItem } from '@/types';
import { Transition } from '@headlessui/react';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

type Organisation = { id: number; name: string; phone: string | null };

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Business settings', href: '/settings/business' }];

export default function Business({ organisation }: { organisation: Organisation }) {
    const { data, setData, patch, errors, processing, recentlySuccessful, isDirty } = useForm({
        name: organisation.name,
        phone: organisation.phone ?? '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        patch(route('business.update'), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Business settings" />

            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall title="Business details" description="Your business name and phone show in the app and on token slips" />

                    <form onSubmit={submit} className="space-y-6">
                        <FormField id="name" label="Business name" error={errors.name}>
                            <Input
                                id="name"
                                value={data.name}
                                onChange={(e) => setData('name', e.target.value)}
                                required
                                maxLength={120}
                                autoComplete="organization"
                                placeholder="e.g. Sri Murugan Parking"
                            />
                        </FormField>

                        <FormField id="phone" label="Business phone" hint="Optional. Mobile or landline, digits only." error={errors.phone}>
                            <Input
                                id="phone"
                                type="tel"
                                inputMode="tel"
                                value={data.phone}
                                onChange={(e) => setData('phone', e.target.value)}
                                maxLength={20}
                                autoComplete="tel"
                                placeholder="e.g. 9876543210"
                            />
                        </FormField>

                        <div className="flex items-center gap-4">
                            <Button disabled={processing || !isDirty}>Save</Button>

                            <Transition
                                show={recentlySuccessful}
                                enter="transition ease-in-out"
                                enterFrom="opacity-0"
                                leave="transition ease-in-out"
                                leaveTo="opacity-0"
                            >
                                <p role="status" className="text-muted-foreground text-sm">
                                    Saved
                                </p>
                            </Transition>
                        </div>
                    </form>
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
