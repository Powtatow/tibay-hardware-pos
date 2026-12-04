import { Head, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { PageHeader } from '@/components/page-header';
import { StatusChip } from '@/components/status-chip';
import { Button } from '@/components/ui/button';
import { peso, qty } from '@/lib/format';
import { transferLabel, transferTone } from '@/lib/transfers';

type Props = {
    totals: { sales: number; count: number; discounts: number; refunds: number };
    byBranch: { id: number; name: string; total: number; count: number }[];
    best: { name: string; base_unit: string; amount: number; qty: number }[];
    byCashier: { name: string; branch: string; count: number; amount: number; discounts: number }[];
    lowStock: { name: string; branch: string; quantity: number; level: number; base_unit: string }[];
    cashDifferences: { name: string; branch: string; shifts: number; short: number; over: number }[];
    stockValue: { name: string; value: number }[];
    transfers: { code: string; from: string; to: string; items: number; status: string; sent_at: string }[];
    branches: { id: number; name: string }[];
    filters: { from: string; to: string; branch: number | null };
    canPickBranch: boolean;
};

const colors = ['var(--line-tagum)', 'var(--line-panabo)', 'var(--chart-3)'];
const th = 'px-4 py-2.5 text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase';
const card = 'rounded-xl border bg-card';

export default function Reports(p: Props) {
    const go = (next: Partial<Props['filters']>) => router.get('/reports', { ...p.filters, ...next }, { preserveState: true, replace: true });
    const exportUrl = `/reports/export?${new URLSearchParams({ from: p.filters.from, to: p.filters.to, ...(p.filters.branch ? { branch: String(p.filters.branch) } : {}) })}`;
    const sum = p.byBranch.reduce((t, b) => t + b.total, 0) || 1;
    const maxBest = p.best[0]?.amount || 1;
    const input = 'h-11 rounded-md border border-input bg-card px-3 text-sm';

    return (
        <>
            <Head title="Reports" />
            <div className="flex flex-col gap-5 p-4 md:p-7">
                <PageHeader title="Reports" eyebrow={`${p.filters.from} to ${p.filters.to}`}>
                    <input aria-label="From" type="date" value={p.filters.from} onChange={(e) => go({ from: e.target.value })} className={input} />
                    <input aria-label="To" type="date" value={p.filters.to} onChange={(e) => go({ to: e.target.value })} className={input} />
                    {p.canPickBranch && (
                        <select aria-label="Branch" value={p.filters.branch ?? ''} onChange={(e) => go({ branch: e.target.value ? Number(e.target.value) : null })} className={input}>
                            <option value="">Both shops</option>
                            {p.branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                        </select>
                    )}
                    <Button asChild className="h-11"><a href={exportUrl}><Download /> Download Excel</a></Button>
                </PageHeader>

                <section aria-label="Totals" className="grid gap-4 [grid-template-columns:repeat(auto-fit,minmax(190px,1fr))]">
                    {[['Total sales', peso(p.totals.sales)], ['Number of sales', p.totals.count.toLocaleString('en-US')], ['Discounts given', peso(p.totals.discounts)], ['Refunds (returns)', peso(p.totals.refunds)]].map(([l, v]) => (
                        <div key={l} className={`${card} flex flex-col gap-1 p-4.5`}>
                            <span className="text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">{l}</span>
                            <span className="font-display text-[28px] font-bold tabular">{v}</span>
                        </div>
                    ))}
                </section>

                {p.byBranch.length > 1 && (
                    <section className={`${card} flex flex-col gap-3 px-5 py-4.5`}>
                        <h2 className="text-base font-bold">Sales by branch</h2>
                        <div className="flex h-4.5 overflow-hidden rounded-md">
                            {p.byBranch.map((b, i) => <div key={b.id} style={{ width: `${(b.total / sum) * 100}%`, background: colors[i] }} />)}
                        </div>
                        <div className="flex flex-wrap justify-between gap-3 text-[13px]">
                            {p.byBranch.map((b, i) => (
                                <span key={b.id} className="inline-flex items-center gap-1.5"><span className="size-2.5 rounded-[3px]" style={{ background: colors[i] }} />{b.name} <strong className="tabular">{peso(b.total)}</strong> · {Math.round((b.total / sum) * 100)}%</span>
                            ))}
                        </div>
                    </section>
                )}

                <div className="flex flex-wrap items-start gap-5">
                    <section className={`${card} flex min-w-0 flex-[3_1_420px] flex-col gap-3.5 px-5 py-4.5`}>
                        <h2 className="text-base font-bold">Best sellers by amount</h2>
                        {p.best.length === 0 && <p className="text-sm text-muted-foreground">No sales in this period.</p>}
                        {p.best.map((b, i) => (
                            <div key={b.name} className="flex flex-col gap-1.5">
                                <div className="flex justify-between gap-3 text-[13px]">
                                    <span className="min-w-0 font-semibold">{b.name} <span className="font-normal text-muted-foreground">· {qty(b.qty)} {b.base_unit}</span></span>
                                    <span className="font-semibold tabular">{peso(b.amount)}</span>
                                </div>
                                <div className="h-2.5 rounded-full bg-background">
                                    <div className={`h-2.5 rounded-full ${i === 0 ? 'bg-safety' : 'bg-primary'}`} style={{ width: `${(b.amount / maxBest) * 100}%` }} />
                                </div>
                            </div>
                        ))}
                    </section>

                    <section className={`${card} min-w-0 flex-[2_1_340px] overflow-hidden`}>
                        <h2 className="px-5 pt-4.5 pb-2.5 text-base font-bold">By cashier</h2>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[360px] text-sm">
                                <thead className="text-left"><tr><th className={th}>Cashier</th><th className={`${th} text-right`}>Sales</th><th className={`${th} text-right`}>Amount</th><th className={`${th} text-right`}>Discounts</th></tr></thead>
                                <tbody>
                                    {p.byCashier.map((c) => (
                                        <tr key={c.name + c.branch} className="border-t border-background">
                                            <td className="px-4 py-3"><div className="font-semibold">{c.name}</div><div className="text-xs text-muted-foreground">{c.branch}</div></td>
                                            <td className="px-4 py-3 text-right tabular">{c.count}</td>
                                            <td className="px-4 py-3 text-right tabular">{peso(c.amount)}</td>
                                            <td className="px-4 py-3 text-right tabular">{peso(c.discounts)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>

                <section className={`${card} overflow-hidden`}>
                    <h2 className="px-5 pt-4.5 pb-2.5 text-base font-bold">Cash differences by cashier</h2>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[480px] text-sm">
                            <thead className="text-left"><tr><th className={th}>Cashier</th><th className={`${th} text-right`}>Shifts</th><th className={`${th} text-right`}>Total short</th><th className={`${th} text-right`}>Total over</th></tr></thead>
                            <tbody>
                                {p.cashDifferences.map((c) => (
                                    <tr key={c.name + c.branch} className="border-t border-background">
                                        <td className="px-4 py-3"><div className="font-semibold">{c.name}</div><div className="text-xs text-muted-foreground">{c.branch}</div></td>
                                        <td className="px-4 py-3 text-right tabular">{c.shifts}</td>
                                        <td className={`px-4 py-3 text-right tabular ${c.short > 0 ? 'font-bold text-bad' : ''}`}>{peso(c.short)}</td>
                                        <td className={`px-4 py-3 text-right tabular ${c.over > 0 ? 'font-semibold text-warn' : ''}`}>{peso(c.over)}</td>
                                    </tr>
                                ))}
                                {p.cashDifferences.length === 0 && <tr><td colSpan={4} className="px-4 py-6 text-center text-muted-foreground">No closed shifts in this period.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                </section>

                <div className="flex flex-wrap items-start gap-5">
                    <section className={`${card} min-w-0 flex-[3_1_420px] overflow-hidden`}>
                        <h2 className="px-5 pt-4.5 pb-2.5 text-base font-bold">Low stock now</h2>
                        <div className="max-h-80 overflow-auto">
                            <table className="w-full min-w-[420px] text-sm">
                                <thead className="text-left"><tr><th className={th}>Item</th><th className={th}>Branch</th><th className={`${th} text-right`}>In stock</th><th className={`${th} text-right`}>Low level</th></tr></thead>
                                <tbody>
                                    {p.lowStock.map((l) => (
                                        <tr key={l.name + l.branch} className="border-t border-background">
                                            <td className="px-4 py-2.5 font-semibold">{l.name}</td>
                                            <td className="px-4 py-2.5">{l.branch}</td>
                                            <td className="px-4 py-2.5 text-right font-bold text-bad tabular">{qty(l.quantity)} {l.base_unit}</td>
                                            <td className="px-4 py-2.5 text-right tabular">{qty(l.level)}</td>
                                        </tr>
                                    ))}
                                    {p.lowStock.length === 0 && <tr><td colSpan={4} className="px-4 py-6 text-center text-muted-foreground">Nothing is low.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </section>
                    <div className="flex min-w-0 flex-[2_1_340px] flex-col gap-5">
                        <section className={`${card} px-5 py-4.5`}>
                            <h2 className="mb-2 text-base font-bold">Stock value at cost</h2>
                            {p.stockValue.map((s) => <div key={s.name} className="flex justify-between border-t border-background py-2 text-sm"><span>{s.name}</span><span className="font-semibold tabular">{peso(s.value)}</span></div>)}
                        </section>
                        <section className={`${card} px-5 py-4.5`}>
                            <h2 className="mb-2 text-base font-bold">Transfers</h2>
                            {p.transfers.length === 0 && <p className="text-sm text-muted-foreground">No transfers in this period.</p>}
                            {p.transfers.slice(0, 8).map((t) => (
                                <div key={t.code} className="flex items-center justify-between gap-2 border-t border-background py-2 text-sm">
                                    <span><span className="font-mono">{t.code}</span> · {t.from} to {t.to} · {t.sent_at}</span>
                                    <StatusChip tone={transferTone[t.status]}>{transferLabel[t.status]}</StatusChip>
                                </div>
                            ))}
                        </section>
                    </div>
                </div>
            </div>
        </>
    );
}

Reports.layout = { breadcrumbs: [{ title: 'Reports', href: '/reports' }] };
