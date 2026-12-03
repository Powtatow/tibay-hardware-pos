import { Head, router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { qty } from '@/lib/format';

type Product = { id: number; name: string; sku: string; base_unit: string; stock: number; units: { id: number; name: string; factor: number }[] };
type Props = { from: { id: number; name: string }; branches: { id: number; name: string }[]; canPickFrom: boolean; products: Product[] };
type Line = { product_id: number; product_unit_id: number | null; qty: string };

export default function TransferCreate({ from, branches, canPickFrom, products }: Props) {
    const others = branches.filter((b) => b.id !== from.id);
    const form = useForm<{ from_branch_id: number; to_branch_id: number | ''; items: Line[] }>({ from_branch_id: from.id, to_branch_id: others[0]?.id ?? '', items: [] });
    const [search, setSearch] = useState('');
    const errors = form.errors as Record<string, string>;
    const byId = useMemo(() => new Map(products.map((p) => [p.id, p])), [products]);
    const matches = search.trim() ? products.filter((p) => (p.name + p.sku).toLowerCase().includes(search.trim().toLowerCase())).slice(0, 8) : [];

    const add = (p: Product) => {
        if (!form.data.items.some((l) => l.product_id === p.id)) form.setData('items', [...form.data.items, { product_id: p.id, product_unit_id: null, qty: '' }]);
        setSearch('');
    };
    const setLine = (i: number, patch: Partial<Line>) => form.setData('items', form.data.items.map((l, j) => (j === i ? { ...l, ...patch } : l)));
    const select = 'h-11 rounded-md border border-input bg-card px-3 text-sm';

    return (
        <>
            <Head title="Send stock" />
            <form className="flex max-w-3xl flex-col gap-5 p-4 md:p-7" onSubmit={(e) => { e.preventDefault(); form.post('/transfers'); }}>
                <PageHeader title="Send stock" eyebrow="Stock leaves your branch now and is added when the other branch presses Receive" />
                <div className="flex flex-wrap items-end gap-3 rounded-xl border bg-card p-4">
                    <label className="flex flex-col gap-1.5 text-sm font-semibold">
                        From
                        {canPickFrom ? (
                            <select value={from.id} onChange={(e) => router.get('/transfers/create', { from: e.target.value })} className={select}>
                                {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                            </select>
                        ) : <span className="flex h-11 items-center font-normal">{from.name}</span>}
                    </label>
                    <label className="flex flex-col gap-1.5 text-sm font-semibold">
                        To
                        <select value={form.data.to_branch_id} onChange={(e) => form.setData('to_branch_id', Number(e.target.value))} className={select}>
                            {others.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                        </select>
                    </label>
                </div>

                <section className="flex flex-col gap-3 rounded-xl border bg-card p-4">
                    <div className="relative">
                        <label htmlFor="tsearch" className="mb-1.5 block text-sm font-semibold">Add an item</label>
                        <Input id="tsearch" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Type item name or SKU" className="h-11" autoComplete="off" />
                        {matches.length > 0 && (
                            <ul className="absolute z-10 mt-1 w-full overflow-hidden rounded-md border bg-popover shadow-md">
                                {matches.map((p) => (
                                    <li key={p.id}>
                                        <button type="button" onClick={() => add(p)} className="flex w-full justify-between gap-2 px-3 py-2.5 text-left text-sm hover:bg-accent">
                                            <span>{p.name}</span><span className="text-muted-foreground tabular">{qty(p.stock)} {p.base_unit} here</span>
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                    {form.data.items.map((l, i) => {
                        const p = byId.get(l.product_id)!;
                        return (
                            <div key={l.product_id} className="flex flex-wrap items-center gap-2 border-t border-background pt-3">
                                <span className="min-w-0 flex-[1_1_200px] font-semibold">{p.name}<span className="block text-xs font-normal text-muted-foreground">{qty(p.stock)} {p.base_unit} in {from.name}</span></span>
                                <label className="sr-only" htmlFor={`tq-${i}`}>Quantity</label>
                                <Input id={`tq-${i}`} inputMode="decimal" value={l.qty} onChange={(e) => setLine(i, { qty: e.target.value })} placeholder="0" className="h-11 w-24 text-center tabular" />
                                <label className="sr-only" htmlFor={`tu-${i}`}>Unit</label>
                                <select id={`tu-${i}`} value={l.product_unit_id ?? ''} onChange={(e) => setLine(i, { product_unit_id: e.target.value ? Number(e.target.value) : null })} className={select}>
                                    <option value="">{p.base_unit}</option>
                                    {p.units.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
                                </select>
                                <Button type="button" variant="outline" size="icon" className="size-11" aria-label={`Remove ${p.name}`} onClick={() => form.setData('items', form.data.items.filter((_, j) => j !== i))}><Trash2 /></Button>
                            </div>
                        );
                    })}
                </section>
                {(errors.transfer || errors.to_branch_id || errors.items) && <p role="alert" className="rounded-md bg-bad-bg px-3 py-2 text-sm text-bad">{errors.transfer || errors.to_branch_id || errors.items}</p>}
                <Button type="submit" variant="safety" className="h-12 w-fit px-6" disabled={form.processing || form.data.items.length === 0}>Send {form.data.items.length} {form.data.items.length === 1 ? 'item' : 'items'}</Button>
            </form>
        </>
    );
}

TransferCreate.layout = { breadcrumbs: [{ title: 'Transfers', href: '/transfers' }, { title: 'Send', href: '/transfers/create' }] };
