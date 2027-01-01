import { getEcho } from '@/lib/echo';
import { useEffect, useState } from 'react';

type Member = { id: number; name: string; role: string };
type Branch = { id: number; name: string };

/** Attendants whose gate app is connected now, from each branch's presence channel. */
export function OnlineAttendants({ branches }: { branches: Branch[] }) {
    const [online, setOnline] = useState<Record<number, Member[]>>({});
    const ids = branches.map((b) => b.id).join(',');

    useEffect(() => {
        const echo = getEcho();
        if (!echo || !ids) return;

        const lotIds = ids.split(',').map(Number);
        lotIds.forEach((id) => {
            const update = (change: (members: Member[]) => Member[]) => setOnline((all) => ({ ...all, [id]: change(all[id] ?? []) }));
            echo.join(`branch.${id}`)
                .here((members: Member[]) => update(() => members))
                .joining((member: Member) => update((members) => [...members.filter((m) => m.id !== member.id), member]))
                .leaving((member: Member) => update((members) => members.filter((m) => m.id !== member.id)));
        });

        return () => {
            lotIds.forEach((id) => echo.leave(`branch.${id}`));
            setOnline({});
        };
    }, [ids]);

    const rows = branches.flatMap((b) => (online[b.id] ?? []).filter((m) => m.role === 'attendant').map((m) => ({ ...m, branch: b.name })));

    return (
        <section className="bg-card rounded-xl border">
            <h2 className="border-b px-4 py-3 text-sm font-semibold">Attendants online now</h2>
            {rows.length === 0 ? (
                <p className="text-muted-foreground px-4 py-6 text-sm">Nobody is connected from the gate app.</p>
            ) : (
                <ul className="flex flex-wrap gap-2 p-4">
                    {rows.map((m) => (
                        <li key={`${m.branch}-${m.id}`} className="bg-muted flex items-center gap-2 rounded-md px-3 py-1.5 text-sm">
                            <span className="size-2 rounded-full bg-green-500" />
                            <span className="font-medium">{m.name}</span>
                            <span className="text-muted-foreground text-xs">{m.branch}</span>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
