import { router } from '@inertiajs/react';

type Option = { id: number; name: string };

/** Filters the current page by branch through the ?branch= query string. */
export function BranchPicker({
    branches,
    value,
    allowAll = true,
    routeName,
}: {
    branches: Option[];
    value: number | null;
    allowAll?: boolean;
    routeName: string;
}) {
    return (
        <label className="flex items-center gap-2 text-sm">
            <span className="text-muted-foreground">Branch</span>
            <select
                className="border-input bg-background focus-visible:ring-ring h-9 rounded-md border px-3 text-sm shadow-xs focus-visible:ring-2 focus-visible:outline-none"
                value={value ?? ''}
                onChange={(e) =>
                    router.get(route(routeName), e.target.value ? { branch: e.target.value } : {}, { preserveState: true, replace: true })
                }
            >
                {allowAll && <option value="">All branches</option>}
                {branches.map((b) => (
                    <option key={b.id} value={b.id}>
                        {b.name}
                    </option>
                ))}
            </select>
        </label>
    );
}
