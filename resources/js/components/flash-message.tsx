import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';

export function FlashMessage() {
    const { flash } = usePage<SharedData>().props;
    if (!flash?.success) return null;

    return (
        <div
            role="status"
            className="border-brand-iris/30 bg-secondary pt-drop text-secondary-foreground flex items-center gap-2 rounded-lg border px-4 py-3 text-sm"
        >
            <CheckCircle2 className="size-4 shrink-0" />
            {flash.success}
        </div>
    );
}
