import { AdminPage } from '@/components/admin-page';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { type Branch, type Paginated } from '@/types';
import { Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';

export default function BranchesIndex({ branches, filters }: { branches: Paginated<Branch>; filters: { search: string } }) {
    const [search, setSearch] = useState(filters.search);

    return (
        <AdminPage title="Branches" breadcrumbs={[{ title: 'Branches', href: '/branches' }]}>
            <PageHeader
                title="Branches"
                description="Each parking spot you run, with its own attendants and rates."
                actions={
                    <Button asChild>
                        <Link href={route('branches.create')}>
                            <Plus /> Add branch
                        </Link>
                    </Button>
                }
            />

            <form
                className="max-w-sm"
                onSubmit={(e) => {
                    e.preventDefault();
                    router.get(route('branches.index'), search ? { search } : {}, { preserveState: true, replace: true });
                }}
            >
                <Input
                    type="search"
                    placeholder="Search branches"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    aria-label="Search branches"
                />
            </form>

            <div className="bg-card overflow-x-auto rounded-xl border">
                <table className="w-full text-sm">
                    <thead className="text-muted-foreground border-b text-left">
                        <tr>
                            <th className="px-4 py-3 font-medium">Branch</th>
                            <th className="px-4 py-3 font-medium">Token prefix</th>
                            <th className="px-4 py-3 text-right font-medium">Inside now</th>
                            <th className="px-4 py-3 text-right font-medium">Attendants</th>
                            <th className="px-4 py-3 font-medium">Status</th>
                            <th className="px-4 py-3" />
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {branches.data.length === 0 && (
                            <tr>
                                <td colSpan={6} className="text-muted-foreground px-4 py-8 text-center">
                                    No branches yet. Add your first parking spot to get started.
                                </td>
                            </tr>
                        )}
                        {branches.data.map((b) => (
                            <tr key={b.id}>
                                <td className="px-4 py-3">
                                    <Link href={route('branches.show', b.id)} className="font-medium hover:underline">
                                        {b.name}
                                    </Link>
                                    {b.address && <div className="text-muted-foreground text-xs">{b.address}</div>}
                                </td>
                                <td className="px-4 py-3 font-mono">{b.token_prefix}</td>
                                <td className="px-4 py-3 text-right tabular-nums">
                                    {b.inside_count}
                                    {b.capacity ? ` / ${b.capacity}` : ''}
                                </td>
                                <td className="px-4 py-3 text-right tabular-nums">{b.attendants_count}</td>
                                <td className="px-4 py-3">{b.active ? 'Open' : 'Closed'}</td>
                                <td className="px-4 py-3 text-right">
                                    <Button variant="link" asChild>
                                        <Link href={route('branches.edit', b.id)}>Edit</Link>
                                    </Button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <Pagination page={branches} />
        </AdminPage>
    );
}
