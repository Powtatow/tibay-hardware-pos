import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { qty } from '@/lib/format';
import { cn } from '@/lib/utils';

type Item = { id: number; name: string; unit_name: string; quantity: number; remaining: number };
type Props = { sale: { id: number; receipt_no: string; sold_at: string; status: string; items: Item[] } | null; notFound: string | null };
type Line = { sale_item_id: number; qty: string; condition: 'good' | 'damaged' };

export default function ReturnCreate({ sale, notFound }: Props) {
    const [receipt, setReceipt] = useState(notFound ?? '');
    const form = useForm<{ sale_id: number; reason: string; items: Line[] }>({
        sale_id: sale?.id ?? 0,
        reason: '',
        items: (sale?.items ?? []).map((i) => ({ sale_item_id: i.id, qty: '', condition: 'good' })),
    });
    const errors = form.errors as Record<string, string>;
    const setLine = (i: number, patch: Partial<Line>) => form.setData('items', form.data.items.map((l, j) => (j === i ? { ...l, ...patch } : l)));

    return (
        <>
            <Head title="Start a return" />
            <div className="flex max-w-3xl flex-col gap-5 p-4 md:p-7">
                <PageHeader title="Start a return" eyebrow="The manager or owner approves it before any refund" />

                <form className="flex flex-wrap gap-2 rounded-xl border bg-card p-4" onSubmit={(e) => { e.preventDefault(); router.get('/returns/create', { receipt }); }}>
                    <label htmlFor="receipt" className="w-full text-sm font-semibold">Receipt number</label>
                    <Input id="receipt" value={receipt} onChange={(e) => setReceipt(e.target.value)} placeholder="A-000123" className="h-11 min-w-0 flex-1 font-mono" />
                    <Button type="submit" variant="outline" className="h-11">Find sale</Button>
                    {notFound && <p role="alert" className="w-full text-sm text-bad">No sale found with receipt {notFound} in your branch.</p>}
                </form>

                {sale && (
                    <form className="flex flex-col gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/returns'); }}>
                        <section className="overflow-hidden rounded-xl border bg-card">
                            <div className="flex justify-between border-b border-background px-4 py-3 text-sm">
                                <span className="font-semibold">Receipt <span className="font-mono">{sale.receipt_no}</span></span>
                                <span className="text-muted-foreground">{sale.sold_at}</span>
                            </div>
                            {sale.items.map((it, i) => (
                                <div key={it.id} className="flex flex-wrap items-center gap-3 border-b border-background px-4 py-3 last:border-0">
                                    <div className="min-w-0 flex-[1_1_200px]">
                                        <div className="font-semibold">{it.name}</div>
                                        <div className="text-xs text-muted-foreground">Bought {qty(it.quantity)} {it.unit_name} · {qty(it.remaining)} can be returned</div>
                                    </div>
                                    <label className="sr-only" htmlFor={`rq-${it.id}`}>Quantity to return</label>
                                    <Input id={`rq-${it.id}`} inputMode="decimal" placeholder="0" disabled={it.remaining <= 0} value={form.data.items[i].qty}
                                        onChange={(e) => setLine(i, { qty: e.target.value })} className="h-11 w-20 text-center tabular" />
                                    <div role="group" aria-label={`Condition of ${it.name}`} className="inline-flex gap-0.5 rounded-lg bg-border p-0.5">
                                        {(['good', 'damaged'] as const).map((c) => (
                                            <button key={c} type="button" aria-pressed={form.data.items[i].condition === c} onClick={() => setLine(i, { condition: c })}
                                                className={cn('h-10 rounded-md px-3 text-sm', form.data.items[i].condition === c ? (c === 'good' ? 'bg-ok-bg font-semibold text-ok' : 'bg-bad-bg font-semibold text-bad') : 'text-ink-2')}>
                                                {c === 'good' ? 'Good' : 'Damaged'}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </section>
                        <div className="flex flex-col gap-1.5">
                            <label htmlFor="reason" className="text-sm font-semibold">Customer's reason</label>
                            <textarea id="reason" rows={3} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)}
                                className="rounded-md border border-input bg-card px-3 py-2 text-base" placeholder="What the customer said" />
                        </div>
                        {(errors.return || errors.reason || errors.items) && <p role="alert" className="rounded-md bg-bad-bg px-3 py-2 text-sm text-bad">{errors.return || errors.reason || errors.items}</p>}
                        <Button type="submit" variant="safety" className="h-12 w-fit px-6" disabled={form.processing}>Send for approval</Button>
                    </form>
                )}
            </div>
        </>
    );
}

ReturnCreate.layout = { breadcrumbs: [{ title: 'Returns', href: '/returns' }, { title: 'New', href: '/returns/create' }] };
