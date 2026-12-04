import { Head, router, usePage } from '@inertiajs/react';
import { Minus, Plus, ScanBarcode, Trash2 } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { ShiftPanel, type OpenShift } from '@/components/shift-panel';
import { peso, qty as fmtQty } from '@/lib/format';
import { cn } from '@/lib/utils';

type Unit = { id: number; name: string; factor: number; price: number };
type Product = {
    id: number;
    name: string;
    sku: string;
    barcode: string | null;
    category: string | null;
    base_unit: string;
    price: number;
    low_stock_level: number;
    stock: number;
    units: Unit[];
};
type Props = {
    branch: { id: number; name: string };
    branches: { id: number; name: string }[];
    products: Product[];
    discountLimit: number | null;
    paper: boolean;
    shift: OpenShift | null;
    pondo: number;
};
type CartLine = { key: string; product: Product; unit: Unit | null; qty: string };

/** "2.5" -> 2500 thousandths; NaN when not a valid amount. */
const toMilli = (s: string) => (/^\d+(\.\d{1,3})?$/.test(s.trim()) ? Math.round(parseFloat(s) * 1000) : NaN);
const toCentavos = (s: string) => {
    const clean = s.replace(/,/g, '').trim();
    return /^\d+(\.\d{1,2})?$/.test(clean) ? Math.round(parseFloat(clean) * 100) : NaN;
};

export default function Pos({ branch, branches, products, discountLimit, paper, shift, pondo }: Props) {
    const errors = usePage().props.errors as Record<string, string>;
    const [search, setSearch] = useState('');
    const [category, setCategory] = useState<string | null>(null);
    const [cart, setCart] = useState<CartLine[]>([]);
    const [method, setMethod] = useState<'cash' | 'gcash'>('cash');
    const [cashGiven, setCashGiven] = useState('');
    const [gcashRef, setGcashRef] = useState('');
    const [discType, setDiscType] = useState<'percent' | 'amount'>('percent');
    const [discValue, setDiscValue] = useState('');
    const [discReason, setDiscReason] = useState('');
    const [busy, setBusy] = useState(false);
    const [soldAt, setSoldAt] = useState('');
    const [gcashPhoto, setGcashPhoto] = useState<File | null>(null);
    const searchRef = useRef<HTMLInputElement>(null);

    const categories = useMemo(() => [...new Set(products.map((p) => p.category).filter(Boolean))] as string[], [products]);
    const results = useMemo(() => {
        const q = search.trim().toLowerCase();
        return products
            .filter((p) => !category || p.category === category)
            .filter((p) => !q || p.name.toLowerCase().includes(q) || p.sku.toLowerCase().includes(q) || p.barcode === search.trim())
            .slice(0, 40);
    }, [products, search, category]);

    const unitPrice = (l: CartLine) => (l.unit ? l.unit.price : l.product.price);
    const lineTotal = (l: CartLine) => {
        const m = toMilli(l.qty);
        return Number.isNaN(m) ? 0 : Math.floor((unitPrice(l) * m + 500) / 1000);
    };
    const subtotal = cart.reduce((s, l) => s + lineTotal(l), 0);
    const discountAmount = (() => {
        if (!discValue.trim()) return 0;
        if (discType === 'percent') {
            const bp = Math.round(parseFloat(discValue) * 100);
            return Number.isNaN(bp) ? 0 : Math.floor((subtotal * bp + 5000) / 10000);
        }
        const c = toCentavos(discValue);
        return Number.isNaN(c) ? 0 : c;
    })();
    const total = Math.max(0, subtotal - discountAmount);
    const cash = toCentavos(cashGiven);
    const change = Number.isNaN(cash) ? null : cash - total;

    const add = (p: Product, unit: Unit | null) => {
        const key = `${p.id}-${unit?.id ?? 'base'}`;
        setCart((c) => {
            const found = c.find((l) => l.key === key);
            if (found) return c.map((l) => (l.key === key ? { ...l, qty: String((toMilli(l.qty) || 0) / 1000 + 1) } : l));
            return [...c, { key, product: p, unit, qty: '1' }];
        });
    };
    const bump = (key: string, by: number) =>
        setCart((c) => c.map((l) => (l.key === key ? { ...l, qty: String(Math.max(0, ((toMilli(l.qty) || 0) + by * 1000) / 1000)) } : l)).filter((l) => l.qty !== '0'));

    const onSearchEnter = () => {
        const exact = products.find((p) => p.barcode && p.barcode === search.trim()) ?? (results.length === 1 ? results[0] : null);
        if (exact) {
            add(exact, null);
            setSearch('');
        }
    };

    const reset = () => {
        setCart([]);
        setCashGiven('');
        setGcashRef('');
        setDiscValue('');
        setDiscReason('');
        setGcashPhoto(null);
    };

    const complete = () => {
        setBusy(true);
        router.post(
            paper ? '/sales/paper' : '/sales',
            {
                sold_at: soldAt,
                branch_id: branch.id,
                lines: cart.map((l) => ({ product_id: l.product.id, product_unit_id: l.unit?.id ?? null, qty: l.qty })),
                payment_method: method,
                cash_given: method === 'cash' ? cashGiven : '',
                gcash_ref: method === 'gcash' ? gcashRef : '',
                discount: discValue.trim() ? { type: discType, value: discValue, reason: discReason } : null,
                ...(method === 'gcash' && gcashPhoto ? { gcash_photo: gcashPhoto } : {}),
            },
            { forceFormData: method === 'gcash' && gcashPhoto !== null, onFinish: () => setBusy(false), onSuccess: () => reset() },
        );
    };

    const noDrawer = !paper && !shift && method === 'cash'; // cash needs an open shift
    const canComplete = cart.length > 0 && !busy && !noDrawer && (!paper || soldAt !== '') && (method === 'gcash' ? gcashRef.trim() !== '' : change !== null && change >= 0);

    return (
        <>
            <Head title={paper ? 'Paper sale' : 'Sell'} />
            <div className="flex flex-wrap content-start gap-5 p-4 md:p-6">
                <section aria-label="Find items" className="flex min-w-0 flex-[3_1_420px] flex-col gap-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h1 className="text-[26px] font-bold">{paper ? 'Enter a paper sale' : 'Sell'}</h1>
                        {branches.length > 0 ? (
                            <label className="flex items-center gap-2 text-sm">
                                Branch
                                <select value={branch.id} onChange={(e) => router.get('/pos', { branch: e.target.value })} className="h-11 rounded-md border border-input bg-card px-3">
                                    {branches.map((b) => (
                                        <option key={b.id} value={b.id}>{b.name}</option>
                                    ))}
                                </select>
                            </label>
                        ) : (
                            <span className="text-sm text-muted-foreground">{branch.name} branch</span>
                        )}
                    </div>
                    {!paper && <ShiftPanel shift={shift} pondo={pondo} branchId={branch.id} />}
                    {paper && (
                        <div className="flex flex-wrap items-end gap-3 rounded-xl border border-dashed border-input bg-surface-2 p-3">
                            <div className="flex flex-col gap-1.5">
                                <label htmlFor="soldAt" className="text-sm font-semibold">When did the sale happen?</label>
                                <Input id="soldAt" type="datetime-local" value={soldAt} onChange={(e) => setSoldAt(e.target.value)} className="h-11 w-fit bg-card" />
                            </div>
                            <p className="flex-[1_1_220px] text-[13px] text-muted-foreground">
                                Copy it from the paper. The sale is marked “From paper”. Stock still can’t go below zero, so do a Recount first if needed.
                            </p>
                        </div>
                    )}
                    <div className="relative">
                        <label htmlFor="search" className="sr-only">Search or scan</label>
                        <ScanBarcode className="pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2 text-muted-foreground" aria-hidden />
                        <Input
                            id="search"
                            ref={searchRef}
                            autoFocus
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter') {
                                    e.preventDefault();
                                    onSearchEnter();
                                }
                            }}
                            placeholder="Scan barcode or type item name / SKU"
                            className="h-[50px] bg-card pl-11 text-base"
                        />
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {[null, ...categories].map((c) => (
                            <button
                                key={c ?? 'all'}
                                type="button"
                                onClick={() => setCategory(c)}
                                className={cn('h-9 rounded-lg border px-3.5 text-sm font-semibold', category === c ? 'border-primary bg-primary text-primary-foreground' : 'bg-card')}
                            >
                                {c ?? 'All'}
                            </button>
                        ))}
                    </div>
                    <div className="overflow-hidden rounded-xl border bg-card">
                        {results.map((p) => {
                            const low = p.stock <= p.low_stock_level;
                            return (
                                <div key={p.id} className="flex flex-wrap items-center gap-3 border-b border-background px-4 py-3.5 last:border-0">
                                    <div className="flex min-w-0 flex-[1_1_220px] flex-col gap-0.5">
                                        <span className="font-semibold">{p.name}</span>
                                        <span className="text-xs text-muted-foreground">
                                            <span className="font-mono">{p.sku}</span> ·{' '}
                                            <span className={cn(low && 'font-semibold text-bad')}>
                                                {low && p.stock > 0 ? 'Low: ' : ''}
                                                {fmtQty(p.stock)} {p.base_unit} left
                                            </span>
                                        </span>
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        {[null, ...p.units].map((u) => (
                                            <button
                                                key={u?.id ?? 'base'}
                                                type="button"
                                                onClick={() => add(p, u)}
                                                className="flex min-h-11 flex-col items-center justify-center rounded-lg border border-input bg-card px-3.5 py-1 leading-tight hover:bg-accent"
                                            >
                                                <span className="text-sm font-semibold tabular">{peso(u ? u.price : p.price)}</span>
                                                <span className="text-[11px] text-muted-foreground">per {u ? u.name : p.base_unit}</span>
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            );
                        })}
                        {results.length === 0 && <p className="px-4 py-10 text-center text-muted-foreground">No items match “{search}”.</p>}
                    </div>
                </section>

                <section aria-label="Cart" className="flex min-w-0 flex-[2_1_340px] flex-col self-start rounded-xl border bg-card">
                    <div className="flex items-center justify-between border-b border-background px-4.5 py-4">
                        <h2 className="text-lg font-bold">Cart · {cart.length} {cart.length === 1 ? 'item' : 'items'}</h2>
                        <Button variant="outline" size="sm" className="h-9" onClick={reset} disabled={cart.length === 0}>Clear</Button>
                    </div>
                    {cart.length === 0 && <p className="px-4.5 py-8 text-center text-sm text-muted-foreground">Scan or tap an item to add it.</p>}
                    {cart.map((l) => (
                        <div key={l.key} className="flex flex-col gap-2 border-b border-background px-4.5 py-3">
                            <div className="flex justify-between gap-3">
                                <span className="min-w-0 font-semibold">{l.product.name}</span>
                                <span className="font-semibold whitespace-nowrap tabular">{peso(lineTotal(l))}</span>
                            </div>
                            <div className="flex items-center gap-2">
                                <Button variant="outline" size="icon" className="size-9" aria-label="Less" onClick={() => bump(l.key, -1)}><Minus /></Button>
                                <label className="sr-only" htmlFor={`q-${l.key}`}>Quantity</label>
                                <Input
                                    id={`q-${l.key}`}
                                    inputMode="decimal"
                                    value={l.qty}
                                    onChange={(e) => setCart((c) => c.map((x) => (x.key === l.key ? { ...x, qty: e.target.value } : x)))}
                                    className={cn('h-9 w-20 text-center font-semibold tabular', Number.isNaN(toMilli(l.qty)) && 'border-bad')}
                                />
                                <Button variant="outline" size="icon" className="size-9" aria-label="More" onClick={() => bump(l.key, 1)}><Plus /></Button>
                                <span className="text-[13px] text-muted-foreground tabular">
                                    {l.unit ? l.unit.name : l.product.base_unit} × {peso(unitPrice(l))}
                                </span>
                                <Button variant="ghost" size="icon" className="ml-auto size-9" aria-label={`Remove ${l.product.name}`} onClick={() => setCart((c) => c.filter((x) => x.key !== l.key))}>
                                    <Trash2 />
                                </Button>
                            </div>
                        </div>
                    ))}

                    <div className="flex flex-col gap-2 border-b border-background px-4.5 py-3.5">
                        <div className="flex justify-between"><span className="text-ink-2">Subtotal</span><span className="tabular">{peso(subtotal)}</span></div>
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="text-ink-2">Discount</span>
                            <select aria-label="Discount type" value={discType} onChange={(e) => setDiscType(e.target.value as 'percent' | 'amount')} className="h-9 rounded-md border border-input bg-card px-2 text-sm">
                                <option value="percent">%</option>
                                <option value="amount">₱</option>
                            </select>
                            <Input aria-label="Discount value" inputMode="decimal" value={discValue} onChange={(e) => setDiscValue(e.target.value)} placeholder="0" className="h-9 w-20 tabular" />
                            <Input aria-label="Discount reason" value={discReason} onChange={(e) => setDiscReason(e.target.value)} placeholder="reason, e.g. suki" className="h-9 min-w-0 flex-1" />
                            <span className="ml-auto text-ok tabular">−{peso(discountAmount)}</span>
                        </div>
                        {discountLimit !== null && <span className="text-xs text-muted-foreground">Your discount limit is {discountLimit / 100}%.</span>}
                        <div className="flex items-baseline justify-between pt-1.5">
                            <span className="text-base font-semibold">Total</span>
                            <span className="font-display text-[32px] font-bold tabular">{peso(total)}</span>
                        </div>
                    </div>

                    <div className="flex flex-col gap-3 px-4.5 pt-3.5 pb-4.5">
                        <div role="group" aria-label="Payment" className="grid grid-cols-2 gap-2">
                            {(['cash', 'gcash'] as const).map((m) => (
                                <Button key={m} variant={method === m ? 'default' : 'outline'} className="h-11" onClick={() => setMethod(m)} aria-pressed={method === m}>
                                    {m === 'cash' ? 'Cash' : 'GCash'}
                                </Button>
                            ))}
                        </div>
                        {method === 'cash' ? (
                            <div className="grid grid-cols-2 items-end gap-3">
                                <div className="flex flex-col gap-1.5">
                                    <label htmlFor="cash" className="text-[13px] font-semibold">Cash given</label>
                                    <Input id="cash" inputMode="decimal" value={cashGiven} onChange={(e) => setCashGiven(e.target.value)} className="h-11 tabular" />
                                </div>
                                <div className="flex flex-col gap-0.5 pb-1.5">
                                    <span className="text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">Change</span>
                                    <span className={cn('text-[22px] font-bold tabular', change !== null && change < 0 && 'text-bad')}>
                                        {change === null ? '—' : change < 0 ? `Short ${peso(-change)}` : peso(change)}
                                    </span>
                                </div>
                            </div>
                        ) : (
                            <div className="flex flex-col gap-1.5">
                                <label htmlFor="gcash" className="text-[13px] font-semibold">GCash reference number</label>
                                <Input id="gcash" value={gcashRef} onChange={(e) => setGcashRef(e.target.value)} className="h-11 font-mono" />
                                <label htmlFor="gcash-photo" className="pt-1 text-[13px] font-semibold">Photo of customer's GCash screen <span className="font-normal text-muted-foreground">(optional)</span></label>
                                <input id="gcash-photo" type="file" accept="image/*" capture="environment" onChange={(e) => setGcashPhoto(e.target.files?.[0] ?? null)}
                                    className="text-sm file:mr-3 file:h-10 file:rounded-md file:border file:border-input file:bg-card file:px-3 file:text-sm" />
                                {errors.gcash_photo && <span className="text-sm text-bad">{errors.gcash_photo}</span>}
                            </div>
                        )}
                        {(errors.sale || errors.branch_id || errors.sold_at) && (
                            <p role="alert" className="rounded-md bg-bad-bg px-3 py-2 text-sm font-medium text-bad">{errors.sale || errors.branch_id || errors.sold_at}</p>
                        )}
                        {noDrawer && <p className="rounded-md bg-warn-bg px-3 py-2 text-sm text-warn">Start your shift to take cash. GCash works without a shift.</p>}
                        <Button variant="safety" className="h-[54px] text-base" disabled={!canComplete} onClick={complete}>
                            {busy ? 'Saving…' : `Complete sale · ${peso(total)}`}
                        </Button>
                    </div>
                </section>
            </div>
        </>
    );
}

Pos.layout = { breadcrumbs: [{ title: 'Sell', href: '/pos' }] };
