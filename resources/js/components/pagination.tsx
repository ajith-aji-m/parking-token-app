import { cn } from '@/lib/utils';
import { type Paginated } from '@/types';
import { Link } from '@inertiajs/react';

export function Pagination<T>({ page }: { page: Paginated<T> }) {
    if (page.last_page <= 1) return null;

    return (
        <nav className="flex flex-wrap items-center justify-between gap-2 text-sm" aria-label="Pages">
            <span className="text-muted-foreground">
                {page.from}–{page.to} of {page.total}
            </span>
            <div className="flex gap-1">
                {page.links.map((link, i) =>
                    link.url ? (
                        <Link
                            key={i}
                            href={link.url}
                            preserveScroll
                            className={cn('rounded-md px-3 py-1.5', link.active ? 'bg-brand-iris text-white' : 'hover:bg-accent')}
                            dangerouslySetInnerHTML={{ __html: link.label }}
                        />
                    ) : (
                        <span key={i} className="text-muted-foreground px-3 py-1.5" dangerouslySetInnerHTML={{ __html: link.label }} />
                    ),
                )}
            </div>
        </nav>
    );
}
