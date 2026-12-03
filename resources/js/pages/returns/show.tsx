import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { StatusChip } from '@/components/status-chip';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { peso, qty } from '@/lib/format';
import { cn } from '@/lib/utils';
import { returnLabel, returnTone } from '@/lib/returns';

type Props = {
    ret: {
        id: number; code: string; branch: string; sale_id: number; receipt_no: string; sold_at: string; reason: string;
        status: string; refund_amount: number; refund_method: string | null; decision_note: string | null;
        requested_by: string; requested_at: string;
        items: { name: string; unit_name: string; quantity: number; unit_price: number; refund_line: number; condition: 'good' | 'damaged' }[];
    };
    canDecide: boolean;
};

/** Approval screen, made to work on the owner's phone. */
export default function ReturnShow({ ret, canDecide }: Props) {
    const errors = usePage().props.errors as Record<string, string>;
    const approve = useForm({ refund_method: 'cash', gcash_ref: '' });
    const reject = useForm({ note: '' });
    const good = ret.items.filter((i) => i.condition === 'good');
    const damaged = ret.items.filter((i) => i.condition === 'damaged');

    return (
        <>
            <Head title={`Return ${ret.code}`} />
            <div className="mx-auto flex w-full max-w-xl flex-col gap-3.5 p-4 md:p-7">
                <header className="flex flex-col gap-2 rounded-xl bg-sidebar p-4 text-white">
                    <div className="flex items-center justify-between">
                        <span className="text-xs tracking-[0.08em] text-sidebar-foreground/80 uppercase">Return request · {ret.branch}</span>
                        <StatusChip tone={returnTone[ret.status]}>{returnLabel[ret.status]}</StatusChip>
                    </div>
                    <h1 className="text-2xl font-bold"><span className="font-mono">{ret.code}</span> · <span className="tabular">{peso(ret.refund_amount)}</span></h1>
                    <span className="text-sm text-sidebar-foreground">Asked by {ret.requested_by} · {ret.requested_at}</span>
                </header>

                <section className="flex flex-col gap-1.5 rounded-xl border bg-card p-4">
                    <span className="text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">Customer's reason</span>
                    <p className="text-base leading-snug">“{ret.reason}”</p>
                </section>

                <section className="overflow-hidden rounded-xl border bg-card">
                    <div className="flex items-center justify-between border-b border-background px-4 py-3">
                        <span className="text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">Items</span>
                        <Link href={`/sales/${ret.sale_id}`} className="text-xs text-muted-foreground hover:underline">Receipt <span className="font-mono">{ret.receipt_no}</span> · {ret.sold_at}</Link>
                    </div>
                    {ret.items.map((i, n) => (
                        <div key={n} className="flex flex-col gap-1.5 border-b border-background px-4 py-3 last:border-0">
                            <div className="flex justify-between gap-2.5"><span className="font-semibold">{i.name}</span><span className="font-semibold tabular">{peso(i.refund_line)}</span></div>
                            <div className="flex items-center justify-between">
                                <span className="text-[13px] text-muted-foreground tabular">{qty(i.quantity)} {i.unit_name} × {peso(i.unit_price)}</span>
                                {i.condition === 'good' ? <StatusChip tone="ok">Good · back to stock</StatusChip> : <StatusChip tone="bad">Damaged · not resold</StatusChip>}
                            </div>
                        </div>
                    ))}
                </section>

                {ret.status === 'waiting' && (
                    <section className="flex flex-col gap-1 rounded-xl border border-dashed border-input bg-surface-2 px-4 py-3 text-[13px] text-ink-2">
                        <span className="font-semibold text-foreground">If you approve</span>
                        <span>Refund {peso(ret.refund_amount)}.</span>
                        {good.map((i, n) => <span key={`g${n}`}>{qty(i.quantity)} {i.unit_name} of {i.name} go back into {ret.branch} stock.</span>)}
                        {damaged.map((i, n) => <span key={`d${n}`}>{qty(i.quantity)} {i.unit_name} of {i.name} is written in the diary as damaged.</span>)}
                    </section>
                )}
                {ret.decision_note && <p className="rounded-md bg-off-bg px-4 py-3 text-sm">Rejected: {ret.decision_note}</p>}
                {ret.status === 'approved' && <p className="rounded-md bg-ok-bg px-4 py-3 text-sm text-ok">Approved · refunded by {ret.refund_method === 'gcash' ? 'GCash' : 'cash'}.</p>}

                {canDecide && (
                    <section className="flex flex-col gap-3 rounded-xl border bg-card p-4">
                        <div role="group" aria-label="Refund by" className="grid grid-cols-2 gap-2">
                            {(['cash', 'gcash'] as const).map((m) => (
                                <Button key={m} type="button" variant={approve.data.refund_method === m ? 'default' : 'outline'} className="h-11" aria-pressed={approve.data.refund_method === m} onClick={() => approve.setData('refund_method', m)}>
                                    Refund by {m === 'cash' ? 'cash' : 'GCash'}
                                </Button>
                            ))}
                        </div>
                        {approve.data.refund_method === 'gcash' && (
                            <Input aria-label="GCash reference" value={approve.data.gcash_ref} onChange={(e) => approve.setData('gcash_ref', e.target.value)} placeholder="GCash reference number" className="h-11 font-mono" />
                        )}
                        <div className="flex flex-col gap-1.5">
                            <label htmlFor="note" className="text-[13px] font-semibold">Note (needed if you reject)</label>
                            <textarea id="note" rows={2} value={reject.data.note} onChange={(e) => reject.setData('note', e.target.value)} className="resize-none rounded-md border border-input bg-card px-3 py-2 text-base" />
                        </div>
                        {(errors.return || errors.note) && <p role="alert" className="text-sm text-bad">{errors.return || errors.note}</p>}
                        <div className="grid grid-cols-[1fr_2fr] gap-2.5">
                            <Button type="button" variant="outline" className="h-12" disabled={reject.processing} onClick={() => reject.post(`/returns/${ret.id}/reject`)}>Reject</Button>
                            <Button type="button" variant="safety" className={cn('h-12')} disabled={approve.processing} onClick={() => approve.post(`/returns/${ret.id}/approve`)}>Approve refund</Button>
                        </div>
                    </section>
                )}
            </div>
        </>
    );
}

ReturnShow.layout = { breadcrumbs: [{ title: 'Returns', href: '/returns' }] };
