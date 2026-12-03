import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';

export type PageLink = { url: string | null; label: string; active: boolean };

export function Pager({ links }: { links: PageLink[] }) {
    if (links.length <= 3) return null;

    return (
        <nav aria-label="Pages" className="flex flex-wrap gap-1">
            {links.map((l, i) => (
                <Link
                    key={i}
                    href={l.url ?? '#'}
                    preserveScroll
                    className={cn('min-w-10 rounded-md border px-3 py-2 text-center text-sm', l.active ? 'bg-primary text-primary-foreground' : 'bg-card', !l.url && 'pointer-events-none opacity-40')}
                    dangerouslySetInnerHTML={{ __html: l.label }}
                />
            ))}
        </nav>
    );
}
