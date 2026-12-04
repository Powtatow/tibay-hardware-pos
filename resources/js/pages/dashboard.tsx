import { Head, Link } from '@inertiajs/react';
import { LineChart, type Point } from '@/components/line-chart';
import { StatusChip } from '@/components/status-chip';
import { Button } from '@/components/ui/button';
import { peso } from '@/lib/format';

type Branch = { id: number; name: string; salesToday: number; salesCount: number; lowStock: number; returnsWaiting: number };
type Props = {
    branches: Branch[];
    last14: (Point & { date: string })[];
    attention: {
        returns: { id: number; code: string; branch: string; amount: number; reason: string }[];
        transfers: { id: number; code: string; from: string; to: string; items: number; sent_at: string }[];
        lowStock: number;
        shortShifts: { id: number; cashier: string; branch: string; difference: number; date: string }[];
        cashOutsWaiting: number;
        gcashUnchecked: number;
        gcashNotFound: number;
    };
    greeting: string;
    today: string;
};

const colors = ['var(--line-tagum)', 'var(--line-panabo)', 'var(--chart-3)', 'var(--chart-4)'];

export default function Dashboard({ branches, last14, attention, greeting, today }: Props) {
    const nothing = attention.returns.length === 0 && attention.transfers.length === 0 && attention.lowStock === 0
        && attention.shortShifts.length === 0 && attention.cashOutsWaiting === 0 && attention.gcashUnchecked === 0 && attention.gcashNotFound === 0;
    const row = (tone: 'bad' | 'warn' | 'info', chip: string, text: string, href: string, action: string) => (
        <div key={text} className="flex flex-wrap items-center gap-3 border-t border-background px-5 py-3">
            <StatusChip tone={tone}>{chip}</StatusChip>
            <span className="min-w-0 flex-[1_1_260px] text-sm">{text}</span>
            <Button asChild variant="outline" className="h-10"><Link href={href}>{action}</Link></Button>
        </div>
    );

    return (
        <>
            <Head title="Dashboard" />
            <div className="flex flex-col gap-6 p-4 md:p-7">
                <header className="flex flex-col gap-1">
                    <span className="text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">{today}</span>
                    <h1 className="text-3xl font-bold">{greeting}</h1>
                </header>

                <section aria-label="Today by branch" className="grid gap-4 [grid-template-columns:repeat(auto-fit,minmax(280px,1fr))]">
                    {branches.map((b, i) => (
                        <div key={b.id} className="flex flex-col gap-4 rounded-xl border bg-card p-5">
                            <h2 className="flex items-center gap-2 text-lg font-bold"><span className="size-2.5 rounded-[3px]" style={{ background: colors[i] }} />{b.name}</h2>
                            <div className="flex flex-col gap-0.5">
                                <span className="text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">Sales today</span>
                                <span className="font-display text-[34px] font-bold tabular">{peso(b.salesToday)}</span>
                            </div>
                            <div className="grid grid-cols-3 gap-3 border-t border-background pt-3.5">
                                <div><div className="text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">Sales</div><div className="text-lg font-semibold tabular">{b.salesCount}</div></div>
                                <div><div className="text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">Low stock</div><div className="text-lg font-semibold text-warn tabular">{b.lowStock}</div></div>
                                <div><div className="text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">Returns</div><div className="text-lg font-semibold tabular">{b.returnsWaiting} waiting</div></div>
                            </div>
                        </div>
                    ))}
                </section>

                <section aria-label="Needs your attention" className="rounded-xl border bg-card py-2">
                    <h2 className="px-5 py-3 text-base font-bold">Needs your attention</h2>
                    {nothing && <p className="border-t border-background px-5 py-4 text-sm text-muted-foreground">All clear. Nothing is waiting for you.</p>}
                    {attention.shortShifts.map((s) => row(s.difference < 0 ? 'bad' : 'warn', s.difference < 0 ? 'Cash short' : 'Cash over', `${s.difference < 0 ? 'Short' : 'Over'} ${peso(Math.abs(s.difference))} · ${s.cashier}, ${s.branch} · ${s.date}`, `/shifts/${s.id}`, 'Open'))}
                    {attention.cashOutsWaiting > 0 && row('warn', 'Cash out', `${attention.cashOutsWaiting} cash out${attention.cashOutsWaiting === 1 ? '' : 's'} waiting for approval`, '/shifts', 'Review')}
                    {attention.gcashNotFound > 0 && row('bad', 'GCash', `${attention.gcashNotFound} GCash payment${attention.gcashNotFound === 1 ? '' : 's'} not found in the last 30 days`, '/gcash?show=not_found', 'See list')}
                    {attention.gcashUnchecked > 0 && row('info', 'GCash', `${attention.gcashUnchecked} GCash payment${attention.gcashUnchecked === 1 ? '' : 's'} not checked yet`, '/gcash', 'Check')}
                    {attention.returns.map((r) => (
                        <div key={r.id} className="flex flex-wrap items-center gap-3 border-t border-background px-5 py-3">
                            <StatusChip tone="warn">Return</StatusChip>
                            <span className="min-w-0 flex-[1_1_260px] text-sm"><span className="font-mono">{r.code}</span> · {r.branch} · {peso(r.amount)} · “{r.reason}”</span>
                            <Button asChild variant="outline" className="h-10"><Link href={`/returns/${r.id}`}>Review</Link></Button>
                        </div>
                    ))}
                    {attention.transfers.map((t) => (
                        <div key={t.id} className="flex flex-wrap items-center gap-3 border-t border-background px-5 py-3">
                            <StatusChip tone="info">Transfer</StatusChip>
                            <span className="min-w-0 flex-[1_1_260px] text-sm"><span className="font-mono">{t.code}</span> · {t.from} to {t.to} · {t.items} items · in transit since {t.sent_at}</span>
                            <Button asChild variant="outline" className="h-10"><Link href={`/transfers/${t.id}`}>Open</Link></Button>
                        </div>
                    ))}
                    {attention.lowStock > 0 && (
                        <div className="flex flex-wrap items-center gap-3 border-t border-background px-5 py-3">
                            <StatusChip tone="bad">Low stock</StatusChip>
                            <span className="min-w-0 flex-[1_1_260px] text-sm">{attention.lowStock} items are at or below their low-stock level</span>
                            <Button asChild variant="outline" className="h-10"><Link href="/products?low=1">See list</Link></Button>
                        </div>
                    )}
                </section>

                <section aria-label="Sales, last 14 days" className="flex flex-col gap-3.5 rounded-xl border bg-card px-5 pt-5 pb-3">
                    <div className="flex flex-col gap-0.5">
                        <h2 className="text-base font-bold">Sales, last 14 days</h2>
                        <span className="text-[13px] text-muted-foreground">Point at a day to compare the shops</span>
                    </div>
                    <LineChart points={last14} series={branches.map((b, i) => ({ id: b.id, name: b.name, color: colors[i] }))} />
                </section>
            </div>
        </>
    );
}

Dashboard.layout = { breadcrumbs: [{ title: 'Dashboard', href: '/dashboard' }] };
