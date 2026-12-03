import { Head, useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

type Props = {
    branches: { id: number; name: string }[];
    products: { id: number; name: string; sku: string; base_unit: string }[];
    reasons: string[];
    productId: number | null;
};

export default function StockAdjust({ branches, products, reasons, productId }: Props) {
    const form = useForm({ branch_id: branches[0]?.id ?? null, product_id: productId ?? (null as number | null), direction: 'remove', qty: '', reason: 'damaged', note: '' });
    const [search, setSearch] = useState(products.find((p) => p.id === productId)?.name ?? '');
    const errors = form.errors as Record<string, string>;
    const picked = products.find((p) => p.id === form.data.product_id);
    const matches = useMemo(() => {
        const q = search.trim().toLowerCase();
        return q && !picked ? products.filter((p) => (p.name + p.sku).toLowerCase().includes(q)).slice(0, 8) : [];
    }, [search, products, picked]);
    const select = 'h-11 rounded-md border border-input bg-card px-3 text-sm';

    return (
        <>
            <Head title="Fix stock" />
            <form className="flex max-w-2xl flex-col gap-5 p-4 md:p-7" onSubmit={(e) => { e.preventDefault(); form.post('/stock/adjust'); }}>
                <PageHeader title="Fix stock" eyebrow="For damaged, lost or recounted items. Every fix goes in the stock diary." />
                <section className="flex flex-col gap-4 rounded-xl border bg-card p-5">
                    {branches.length > 0 && (
                        <label className="flex flex-col gap-1.5 text-sm font-semibold">
                            Branch
                            <select value={form.data.branch_id ?? ''} onChange={(e) => form.setData('branch_id', Number(e.target.value))} className={select}>
                                {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                            </select>
                        </label>
                    )}
                    <div className="relative flex flex-col gap-1.5">
                        <label htmlFor="aprod" className="text-sm font-semibold">Item</label>
                        <Input id="aprod" value={search} autoComplete="off" placeholder="Type item name or SKU" className="h-11"
                            onChange={(e) => { setSearch(e.target.value); form.setData('product_id', null); }} />
                        {matches.length > 0 && (
                            <ul className="absolute top-full z-10 mt-1 w-full overflow-hidden rounded-md border bg-popover shadow-md">
                                {matches.map((p) => (
                                    <li key={p.id}><button type="button" className="w-full px-3 py-2.5 text-left text-sm hover:bg-accent" onClick={() => { form.setData('product_id', p.id); setSearch(p.name); }}>{p.name} <span className="font-mono text-xs text-muted-foreground">{p.sku}</span></button></li>
                                ))}
                            </ul>
                        )}
                        <InputError message={errors.product_id} />
                    </div>
                    <div className="flex flex-wrap items-end gap-3">
                        <div role="group" aria-label="Add or remove" className="inline-flex gap-0.5 rounded-lg bg-border p-0.5">
                            {(['remove', 'add'] as const).map((d) => (
                                <button key={d} type="button" aria-pressed={form.data.direction === d} onClick={() => form.setData('direction', d)}
                                    className={cn('h-10 rounded-md px-3.5 text-sm', form.data.direction === d ? 'bg-card font-semibold' : 'text-ink-2')}>
                                    {d === 'remove' ? 'Remove' : 'Add'}
                                </button>
                            ))}
                        </div>
                        <div className="flex flex-col gap-1.5">
                            <label htmlFor="aqty" className="text-sm font-semibold">Quantity {picked ? `(${picked.base_unit})` : ''}</label>
                            <Input id="aqty" inputMode="decimal" value={form.data.qty} onChange={(e) => form.setData('qty', e.target.value)} className="h-11 w-32 tabular" />
                        </div>
                        <label className="flex flex-col gap-1.5 text-sm font-semibold">
                            Reason
                            <select value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} className={cn(select, 'capitalize')}>
                                {reasons.map((r) => <option key={r} value={r}>{r}</option>)}
                            </select>
                        </label>
                    </div>
                    <InputError message={errors.qty} />
                    <div className="flex flex-col gap-1.5">
                        <label htmlFor="anote" className="text-sm font-semibold">Note {form.data.reason === 'other' ? '' : '(optional)'}</label>
                        <Input id="anote" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} className="h-11" />
                        <InputError message={errors.note} />
                    </div>
                </section>
                <Button type="submit" variant="safety" className="h-12 w-fit px-6" disabled={form.processing || !form.data.product_id}>Save fix</Button>
            </form>
        </>
    );
}

StockAdjust.layout = { breadcrumbs: [{ title: 'Stock diary', href: '/diary' }, { title: 'Fix stock', href: '/stock/adjust' }] };
