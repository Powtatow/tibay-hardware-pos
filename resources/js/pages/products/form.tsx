import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type UnitRow = { name: string; factor: string; price: string };
type ProductForm = {
    name: string;
    sku: string;
    barcode: string;
    category_id: number | '';
    base_unit: string;
    price: string;
    cost: string;
    low_stock_level: string;
    active: boolean;
    units: UnitRow[];
};
type Props = {
    product: (Omit<ProductForm, 'barcode'> & { id: number; barcode: string | null }) | null;
    categories: { id: number; name: string }[];
};

export default function ProductFormPage({ product, categories }: Props) {
    const form = useForm<ProductForm>({
        name: product?.name ?? '',
        sku: product?.sku ?? '',
        barcode: product?.barcode ?? '',
        category_id: product?.category_id ?? '',
        base_unit: product?.base_unit ?? 'piece',
        price: product?.price ?? '',
        cost: product?.cost ?? '',
        low_stock_level: product?.low_stock_level ?? '0',
        active: product?.active ?? true,
        units: product?.units ?? [],
    });
    const { data, setData, errors, processing } = form;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (product) form.put(`/products/${product.id}`);
        else form.post('/products');
    };
    const setUnit = (i: number, key: keyof UnitRow, value: string) =>
        setData('units', data.units.map((u, j) => (j === i ? { ...u, [key]: value } : u)));
    const err = (k: string) => (errors as Record<string, string>)[k];

    const field = (id: keyof ProductForm, label: string, props: Record<string, unknown> = {}) => (
        <div className="flex flex-col gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <Input id={id} value={String(data[id] ?? '')} onChange={(e) => setData(id, e.target.value as never)} className="h-11" {...props} />
            <InputError message={err(id)} />
        </div>
    );

    return (
        <>
            <Head title={product ? `Edit ${product.name}` : 'Add product'} />
            <form onSubmit={submit} className="flex max-w-3xl flex-col gap-6 p-4 md:p-7">
                <PageHeader title={product ? 'Edit product' : 'Add product'} />

                <section className="grid gap-4 rounded-xl border bg-card p-5 sm:grid-cols-2">
                    <div className="sm:col-span-2">{field('name', 'Name')}</div>
                    {field('sku', 'SKU', { className: 'h-11 font-mono' })}
                    {field('barcode', 'Barcode (optional)', { className: 'h-11 font-mono' })}
                    <div className="flex flex-col gap-1.5">
                        <Label htmlFor="category_id">Category</Label>
                        <select id="category_id" value={data.category_id} onChange={(e) => setData('category_id', Number(e.target.value))} className="h-11 rounded-md border border-input bg-card px-3 text-sm">
                            <option value="">Pick a category</option>
                            {categories.map((c) => (
                                <option key={c.id} value={c.id}>{c.name}</option>
                            ))}
                        </select>
                        <InputError message={err('category_id')} />
                    </div>
                    {field('base_unit', 'Base unit (smallest unit counted)', { placeholder: 'piece, kilo, meter, bag' })}
                    {field('price', 'Price per base unit (₱)', { inputMode: 'decimal', className: 'h-11 tabular' })}
                    {field('cost', 'Cost per base unit (₱)', { inputMode: 'decimal', className: 'h-11 tabular' })}
                    {field('low_stock_level', 'Low-stock level (base units)', { inputMode: 'decimal', className: 'h-11 tabular' })}
                    <label className="flex items-center gap-2 self-end pb-2.5 text-sm">
                        <input type="checkbox" checked={data.active} onChange={(e) => setData('active', e.target.checked)} className="size-4" />
                        Can be sold
                    </label>
                </section>

                <section className="flex flex-col gap-3 rounded-xl border bg-card p-5">
                    <div className="flex items-center justify-between gap-3">
                        <div>
                            <h2 className="text-lg font-bold">Other selling units</h2>
                            <p className="text-sm text-muted-foreground">Example: box = 25 kilo. Stock is still counted in {data.base_unit || 'the base unit'}.</p>
                        </div>
                        <Button type="button" variant="outline" className="h-11" onClick={() => setData('units', [...data.units, { name: '', factor: '', price: '' }])}>
                            <Plus /> Add unit
                        </Button>
                    </div>
                    {data.units.map((u, i) => (
                        <div key={i} className="grid grid-cols-[1fr_1fr_1fr_auto] items-start gap-2">
                            <div>
                                <Label htmlFor={`u-name-${i}`} className="sr-only">Unit name</Label>
                                <Input id={`u-name-${i}`} placeholder="box" value={u.name} onChange={(e) => setUnit(i, 'name', e.target.value)} className="h-11" />
                                <InputError message={err(`units.${i}.name`)} />
                            </div>
                            <div>
                                <Label htmlFor={`u-factor-${i}`} className="sr-only">How many base units</Label>
                                <Input id={`u-factor-${i}`} placeholder={`how many ${data.base_unit}`} inputMode="decimal" value={u.factor} onChange={(e) => setUnit(i, 'factor', e.target.value)} className="h-11 tabular" />
                                <InputError message={err(`units.${i}.factor`)} />
                            </div>
                            <div>
                                <Label htmlFor={`u-price-${i}`} className="sr-only">Price</Label>
                                <Input id={`u-price-${i}`} placeholder="price ₱" inputMode="decimal" value={u.price} onChange={(e) => setUnit(i, 'price', e.target.value)} className="h-11 tabular" />
                                <InputError message={err(`units.${i}.price`)} />
                            </div>
                            <Button type="button" variant="outline" size="icon" className="size-11" aria-label="Remove unit" onClick={() => setData('units', data.units.filter((_, j) => j !== i))}>
                                <Trash2 />
                            </Button>
                        </div>
                    ))}
                </section>

                <div className="flex gap-2.5">
                    <Button type="submit" disabled={processing} variant="safety" className="h-12 px-6">{product ? 'Save product' : 'Add product'}</Button>
                    <Button asChild variant="outline" className="h-12"><Link href="/products">Cancel</Link></Button>
                </div>
            </form>
        </>
    );
}

ProductFormPage.layout = { breadcrumbs: [{ title: 'Products', href: '/products' }] };
