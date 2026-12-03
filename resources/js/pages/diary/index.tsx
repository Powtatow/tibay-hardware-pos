import { Head, Link, router } from '@inertiajs/react';
import { PageHeader } from '@/components/page-header';
import { Pager, type PageLink } from '@/components/pager';
import { Button } from '@/components/ui/button';
import { qty } from '@/lib/format';
import { cn } from '@/lib/utils';

type Row = { id: number; at: string; product: string; base_unit: string; branch: string; change: number; balance_after: number; reason: string; note: string | null; user: string; link: string | null };
type Filters = { branch?: string; reason?: string; from?: string; to?: string; product?: string };
type Props = { logs: { data: Row[]; links: PageLink[] }; branches: { id: number; name: string }[]; reasons: string[]; filters: Filters };

const reasonLabel = (r: string) => r.replace(/_/g, ' ');

export default function Diary({ logs, branches, reasons, filters }: Props) {
    const go = (next: Filters) => router.get('/diary', { ...filters, ...next }, { preserveState: true, replace: true });
    const select = 'h-11 rounded-md border border-input bg-card px-3 text-sm capitalize';

    return (
        <>
            <Head title="Stock diary" />
            <div className="flex flex-col gap-5 p-4 md:p-7">
                <PageHeader title="Stock diary" eyebrow="Every stock change: who, when and why. Rows can't be edited.">
                    <Button asChild variant="outline" className="h-11"><Link href="/stock/adjust">Fix stock</Link></Button>
                </PageHeader>
                <div className="flex flex-wrap gap-2.5">
                    {branches.length > 0 && (
                        <select aria-label="Branch" value={filters.branch ?? ''} onChange={(e) => go({ branch: e.target.value || undefined })} className={select}>
                            <option value="">Both shops</option>
                            {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                        </select>
                    )}
                    <select aria-label="Reason" value={filters.reason ?? ''} onChange={(e) => go({ reason: e.target.value || undefined })} className={select}>
                        <option value="">All reasons</option>
                        {reasons.map((r) => <option key={r} value={r}>{reasonLabel(r)}</option>)}
                    </select>
                    <input aria-label="From date" type="date" value={filters.from ?? ''} onChange={(e) => go({ from: e.target.value || undefined })} className={select} />
                    <input aria-label="To date" type="date" value={filters.to ?? ''} onChange={(e) => go({ to: e.target.value || undefined })} className={select} />
                </div>
                <div className="overflow-x-auto rounded-xl border bg-card">
                    <table className="w-full min-w-[820px] text-sm">
                        <thead className="bg-surface-2 text-left text-[11px] tracking-[0.08em] text-muted-foreground uppercase">
                            <tr>
                                <th className="px-4 py-2.5 font-semibold">When</th>
                                <th className="px-4 py-2.5 font-semibold">Item</th>
                                <th className="px-4 py-2.5 font-semibold">Branch</th>
                                <th className="px-4 py-2.5 text-right font-semibold">Change</th>
                                <th className="px-4 py-2.5 text-right font-semibold">Left after</th>
                                <th className="px-4 py-2.5 font-semibold">Why</th>
                                <th className="px-4 py-2.5 font-semibold">Who</th>
                            </tr>
                        </thead>
                        <tbody>
                            {logs.data.map((l) => (
                                <tr key={l.id} className="border-t border-background">
                                    <td className="px-4 py-2.5 whitespace-nowrap text-ink-2">{l.at}</td>
                                    <td className="px-4 py-2.5 font-semibold">{l.product}</td>
                                    <td className="px-4 py-2.5">{l.branch}</td>
                                    <td className={cn('px-4 py-2.5 text-right font-semibold tabular', l.change < 0 ? 'text-bad' : l.change > 0 ? 'text-ok' : 'text-muted-foreground')}>
                                        {l.change > 0 ? '+' : ''}{qty(l.change)} {l.base_unit}
                                    </td>
                                    <td className="px-4 py-2.5 text-right tabular">{qty(l.balance_after)}</td>
                                    <td className="px-4 py-2.5">
                                        {l.link ? <Link href={l.link} className="capitalize hover:underline">{reasonLabel(l.reason)}</Link> : <span className="capitalize">{reasonLabel(l.reason)}</span>}
                                        {l.note && <span className="block text-xs text-muted-foreground">{l.note}</span>}
                                    </td>
                                    <td className="px-4 py-2.5">{l.user}</td>
                                </tr>
                            ))}
                            {logs.data.length === 0 && <tr><td colSpan={7} className="px-4 py-10 text-center text-muted-foreground">Nothing in the diary for these filters.</td></tr>}
                        </tbody>
                    </table>
                </div>
                <Pager links={logs.links} />
            </div>
        </>
    );
}

Diary.layout = { breadcrumbs: [{ title: 'Stock diary', href: '/diary' }] };
