import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { PageHeader } from '@/components/page-header';
import { StatusChip } from '@/components/status-chip';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { peso, qty } from '@/lib/format';
import { cn } from '@/lib/utils';

type Unit = { id: number; name: string; factor: number; price: number };
type Row = {
    id: number;
    name: string;
    sku: string;
    category: string | null;
    base_unit: string;
    price: number;
    units: Unit[];
    stock: Record<string, number>;
    low_stock_level: number;
    low: boolean;
    active: boolean;
};
type Props = {
    products: { data: Row[]; links: { url: string | null; label: string; active: boolean }[]; total: number };
    branches: { id: number; name: string }[];
    categories: { id: number; name: string }[];
    filters: { q: string; category: number | null; low: boolean };
    canEdit: boolean;
};

export default function ProductsIndex({ products, branches, categories, filters, canEdit }: Props) {
    const [q, setQ] = useState(filters.q);
    const go = (next: Partial<Props['filters']>) =>
        router.get('/products', { ...filters, ...next, q: next.q ?? q }, { preserveState: true, replace: true });

    const status = (r: Row) => {
        const values = branches.map((b) => r.stock[b.id] ?? 0);
        if (values.every((v) => v === 0)) return <StatusChip tone="off">Out of stock</StatusChip>;
        if (r.low) return <StatusChip tone="bad">Low stock</StatusChip>;
        return <StatusChip tone="ok">In stock</StatusChip>;
    };

    return (
        <>
            <Head title="Products & stock" />
            <div className="flex flex-col gap-5 p-4 md:p-7">
                <PageHeader eyebrow={`${products.total} products`} title="Products & stock">
                    {canEdit && (
                        <Button asChild variant="safety" className="h-11">
                            <Link href="/products/create">Add product</Link>
                        </Button>
                    )}
                </PageHeader>

                <form
                    className="flex flex-wrap items-center gap-2.5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        go({ q });
                    }}
                >
                    <label htmlFor="psearch" className="sr-only">Search products</label>
                    <Input id="psearch" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search name, SKU or barcode" className="h-11 min-w-0 flex-[1_1_260px] bg-card" />
                    <label htmlFor="cat" className="sr-only">Category</label>
                    <select
                        id="cat"
                        value={filters.category ?? ''}
                        onChange={(e) => go({ category: e.target.value ? Number(e.target.value) : null })}
                        className="h-11 rounded-md border border-input bg-card px-3 text-sm"
                    >
                        <option value="">All categories</option>
                        {categories.map((c) => (
                            <option key={c.id} value={c.id}>{c.name}</option>
                        ))}
                    </select>
                    <div role="group" aria-label="Show" className="inline-flex gap-0.5 rounded-lg bg-border p-0.5">
                        {[false, true].map((low) => (
                            <button
                                key={String(low)}
                                type="button"
                                onClick={() => go({ low })}
                                className={cn('h-10 rounded-md px-3.5 text-sm', filters.low === low ? 'bg-card font-semibold' : 'text-ink-2')}
                            >
                                {low ? 'Low stock only' : 'All'}
                            </button>
                        ))}
                    </div>
                </form>

                <div className="overflow-x-auto rounded-xl border bg-card">
                    <table className="w-full min-w-[820px] border-collapse text-sm">
                        <thead className="bg-surface-2 text-left text-[11px] tracking-[0.08em] text-muted-foreground uppercase">
                            <tr>
                                <th className="px-3.5 py-2.5 font-semibold">Product</th>
                                <th className="px-3.5 py-2.5 font-semibold">Category</th>
                                <th className="px-3.5 py-2.5 font-semibold">Sold as</th>
                                <th className="px-3.5 py-2.5 text-right font-semibold">Price</th>
                                {branches.map((b) => (
                                    <th key={b.id} className="px-3.5 py-2.5 text-right font-semibold">{b.name}</th>
                                ))}
                                <th className="px-3.5 py-2.5 font-semibold">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {products.data.map((r) => (
                                <tr key={r.id} className="border-t border-background">
                                    <td className="px-3.5 py-3">
                                        {canEdit ? (
                                            <Link href={`/products/${r.id}/edit`} className="font-semibold hover:underline">{r.name}</Link>
                                        ) : (
                                            <span className="font-semibold">{r.name}</span>
                                        )}
                                        <div className="font-mono text-xs text-muted-foreground">{r.sku}</div>
                                    </td>
                                    <td className="px-3.5 py-3 text-ink-2">{r.category}</td>
                                    <td className="px-3.5 py-3 text-[13px] text-ink-2">
                                        {[r.base_unit, ...r.units.map((u) => `${u.name} = ${qty(u.factor)} ${r.base_unit}`)].join(' · ')}
                                    </td>
                                    <td className="px-3.5 py-3 text-right font-semibold tabular">{peso(r.price)}</td>
                                    {branches.map((b) => {
                                        const v = r.stock[b.id] ?? 0;
                                        return (
                                            <td key={b.id} className={cn('px-3.5 py-3 text-right tabular', v <= r.low_stock_level && 'font-bold text-bad')}>
                                                {qty(v)}
                                            </td>
                                        );
                                    })}
                                    <td className="px-3.5 py-3">{status(r)}</td>
                                </tr>
                            ))}
                            {products.data.length === 0 && (
                                <tr>
                                    <td colSpan={5 + branches.length} className="px-3.5 py-10 text-center text-muted-foreground">No products match.</td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                <nav aria-label="Pages" className="flex flex-wrap gap-1">
                    {products.links.map((l, i) => (
                        <Link
                            key={i}
                            href={l.url ?? '#'}
                            preserveScroll
                            className={cn('min-w-10 rounded-md border px-3 py-2 text-center text-sm', l.active ? 'bg-primary text-primary-foreground' : 'bg-card', !l.url && 'pointer-events-none opacity-40')}
                            dangerouslySetInnerHTML={{ __html: l.label }}
                        />
                    ))}
                </nav>
                <p className="text-[13px] text-muted-foreground">Red numbers are at or below that item's low-stock level. Stock is counted in the smallest unit.</p>
            </div>
        </>
    );
}

ProductsIndex.layout = { breadcrumbs: [{ title: 'Products', href: '/products' }] };
