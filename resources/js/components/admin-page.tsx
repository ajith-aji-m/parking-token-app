import { FlashMessage } from '@/components/flash-message';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { type ReactNode } from 'react';

export function AdminPage({ title, breadcrumbs, children }: { title: string; breadcrumbs: BreadcrumbItem[]; children: ReactNode }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />
            <div className="pt-page flex flex-1 flex-col gap-5 p-4 md:p-6">
                <FlashMessage />
                {children}
            </div>
        </AppLayout>
    );
}
