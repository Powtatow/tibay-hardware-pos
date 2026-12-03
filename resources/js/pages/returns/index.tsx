import { Head, Link, router } from '@inertiajs/react';
import { PageHeader } from '@/components/page-header';
import { Pager, type PageLink } from '@/components/pager';
import { StatusChip } from '@/components/status-chip';
import { Button } from '@/components/ui/button';
import { peso } from '@/lib/format';
import { returnLabel, returnTone } from '@/lib/returns';
import { cn } from '@/lib/utils';

type Row = { id: number; code: string; receipt_no: string; branch: string; reason: string; refund_amount: number; status: string; requested_at: string; requested_by: string };
type Props = { returns: { data: Row[]; links: PageLink[] }; status: string };

export default function ReturnsIndex({ returns, status }: Props) {
    return (
        <>
            <Head title="Returns" />
            <div className="flex flex-col gap-5 p-4 md:p-7">
                <PageHeader title="Returns">
                    <Button asChild variant="safety" className="h-11"><Link href="/returns/create">Start a return</Link></Button>
                </PageHeader>
                <div role="group" aria-label="Show" className="inline-flex w-fit flex-wrap gap-0.5 rounded-lg bg-border p-0.5">
                    {['waiting', 'approved', 'rejected', 'all'].map((s) => (
                        <button key={s} type="button" onClick={() => router.get('/returns', { status: s }, { preserveState: true })}
                            className={cn('h-10 rounded-md px-3.5 text-sm capitalize', status === s ? 'bg-card font-semibold' : 'text-ink-2')}>
                            {s}
                        </button>
                    ))}
                </div>
                <div className="flex flex-col overflow-hidden rounded-xl border bg-card">
                    {returns.data.map((r) => (
                        <Link key={r.id} href={`/returns/${r.id}`} className="flex flex-wrap items-center gap-3 border-b border-background px-4 py-3.5 last:border-0 hover:bg-surface-2">
                            <span className="font-mono font-medium">{r.code}</span>
                            <span className="min-w-0 flex-[1_1_240px] text-sm">
                                {r.branch} · receipt <span className="font-mono">{r.receipt_no}</span> · “{r.reason}”
                                <span className="block text-xs text-muted-foreground">{r.requested_by} · {r.requested_at}</span>
                            </span>
                            <span className="font-semibold tabular">{peso(r.refund_amount)}</span>
                            <StatusChip tone={returnTone[r.status]}>{returnLabel[r.status]}</StatusChip>
                        </Link>
                    ))}
                    {returns.data.length === 0 && <p className="px-4 py-10 text-center text-muted-foreground">No returns here.</p>}
                </div>
                <Pager links={returns.links} />
            </div>
        </>
    );
}

ReturnsIndex.layout = { breadcrumbs: [{ title: 'Returns', href: '/returns' }] };
