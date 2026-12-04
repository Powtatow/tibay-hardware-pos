import { Head, router, usePage } from '@inertiajs/react';
import { PageHeader } from '@/components/page-header';
import { StatusChip } from '@/components/status-chip';
import { Button } from '@/components/ui/button';
import { peso } from '@/lib/format';
import { cn } from '@/lib/utils';

type Row = { kind: 'sale' | 'refund'; id: number; ref: string; has_photo: boolean; branch: string; check: string; amount: number; label: string; at: string };

export default function GcashIndex({ rows, show }: { rows: Row[]; show: string }) {
    const errors = usePage().props.errors as Record<string, string>;
    const mark = (r: Row, result: 'found' | 'not_found') =>
        router.post(`/gcash/${r.kind === 'sale' ? 'sales' : 'returns'}/${r.id}`, { result }, { preserveScroll: true });

    return (
        <>
            <Head title="GCash check" />
            <div className="flex max-w-3xl flex-col gap-5 p-4 md:p-7">
                <PageHeader title="GCash check" eyebrow="Open the shop's GCash app and look for each reference number. Each one can only be marked once." />
                <div role="group" aria-label="Show" className="inline-flex w-fit flex-wrap gap-0.5 rounded-lg bg-border p-0.5">
                    {[['unchecked', 'Not checked'], ['not_found', 'Not found'], ['found', 'Found'], ['all', 'All']].map(([v, l]) => (
                        <button key={v} type="button" onClick={() => router.get('/gcash', { show: v }, { preserveState: true })} className={cn('h-10 rounded-md px-3.5 text-sm', show === v ? 'bg-card font-semibold' : 'text-ink-2')}>{l}</button>
                    ))}
                </div>
                {errors.gcash && <p role="alert" className="rounded-md bg-bad-bg px-3 py-2 text-sm text-bad">{errors.gcash}</p>}
                <div className="overflow-hidden rounded-xl border bg-card">
                    {rows.map((r) => (
                        <div key={`${r.kind}${r.id}`} className="flex flex-wrap items-center gap-3 border-b border-background px-4 py-3 last:border-0">
                            {r.has_photo && (
                                <a href={`/sales/${r.id}/gcash-photo`} target="_blank" rel="noreferrer" className="shrink-0">
                                    <img src={`/sales/${r.id}/gcash-photo`} alt="Customer's GCash screen" className="h-14 w-9 rounded border object-cover" />
                                </a>
                            )}
                            <div className="min-w-0 flex-[1_1_220px]">
                                <div className="font-mono text-base font-medium">{r.ref}</div>
                                <div className="text-xs text-muted-foreground">{r.label} · {r.branch} · {r.at}</div>
                            </div>
                            <span className="font-semibold tabular">{r.kind === 'refund' ? '−' : ''}{peso(r.amount)}</span>
                            {r.check === 'unchecked' ? (
                                <div className="flex gap-2">
                                    <Button variant="outline" className="h-10" onClick={() => mark(r, 'not_found')}>Not found</Button>
                                    <Button variant="safety" className="h-10" onClick={() => mark(r, 'found')}>Found</Button>
                                </div>
                            ) : r.check === 'found' ? <StatusChip tone="ok">Found</StatusChip> : <StatusChip tone="bad">Not found</StatusChip>}
                        </div>
                    ))}
                    {rows.length === 0 && <p className="px-4 py-10 text-center text-muted-foreground">Nothing here.</p>}
                </div>
            </div>
        </>
    );
}

GcashIndex.layout = { breadcrumbs: [{ title: 'GCash check', href: '/gcash' }] };
