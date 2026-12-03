import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { PageHeader } from '@/components/page-header';
import { Pager, type PageLink } from '@/components/pager';
import { StatusChip } from '@/components/status-chip';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { peso } from '@/lib/format';

type Row = { id: number; receipt_no: string; sold_at: string; branch: string; cashier: string; total: number; payment_method: string; status: string; is_paper: boolean };
type Filters = { q: string; status: string | null; date: string | null; branch: number | null };
type Props = { sales: { data: Row[]; links: PageLink[]; total: number }; branches: { id: number; name: string }[]; filters: Filters };

export default function SalesIndex({ sales, branches, filters }: Props) {
    const [q, setQ] = useState(filters.q);
    const role = usePage().props.auth.user.role;
    const go = (next: Partial<Filters>) => router.get('/sales', { ...filters, q, ...next }, { preserveState: true, replace: true });
    const select = 'h-11 rounded-md border border-input bg-card px-3 text-sm';

    return (
        <>
            <Head title="Sales" />
            <div className="flex flex-col gap-5 p-4 md:p-7">
                <PageHeader eyebrow={`${sales.total} sales`} title="Sales">
                    {role !== 'cashier' && (
                        <Button asChild variant="outline" className="h-11"><Link href="/sales/paper">Enter paper sale</Link></Button>
                    )}
                </PageHeader>
                <form className="flex flex-wrap gap-2.5" onSubmit={(e) => { e.preventDefault(); go({ q }); }}>
                    <label htmlFor="sq" className="sr-only">Receipt number</label>
                    <Input id="sq" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Receipt number, e.g. A-000123" className="h-11 min-w-0 flex-[1_1_220px] bg-card font-mono" />
                    <label htmlFor="sdate" className="sr-only">Date</label>
                    <input id="sdate" type="date" value={filters.date ?? ''} onChange={(e) => go({ date: e.target.value || null })} className={select} />
                    <label htmlFor="sstatus" className="sr-only">Status</label>
                    <select id="sstatus" value={filters.status ?? ''} onChange={(e) => go({ status: e.target.value || null })} className={select}>
                        <option value="">All</option>
                        <option value="completed">Completed</option>
                        <option value="voided">Voided</option>
                    </select>
                    {branches.length > 0 && (
                        <>
                            <label htmlFor="sbranch" className="sr-only">Branch</label>
                            <select id="sbranch" value={filters.branch ?? ''} onChange={(e) => go({ branch: e.target.value ? Number(e.target.value) : null })} className={select}>
                                <option value="">Both shops</option>
                                {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                            </select>
                        </>
                    )}
                </form>
                <div className="overflow-x-auto rounded-xl border bg-card">
                    <table className="w-full min-w-[720px] text-sm">
                        <thead className="bg-surface-2 text-left text-[11px] tracking-[0.08em] text-muted-foreground uppercase">
                            <tr>
                                <th className="px-4 py-2.5 font-semibold">Receipt</th>
                                <th className="px-4 py-2.5 font-semibold">When</th>
                                <th className="px-4 py-2.5 font-semibold">Branch</th>
                                <th className="px-4 py-2.5 font-semibold">Cashier</th>
                                <th className="px-4 py-2.5 font-semibold">Paid by</th>
                                <th className="px-4 py-2.5 text-right font-semibold">Total</th>
                                <th className="px-4 py-2.5 font-semibold">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {sales.data.map((s) => (
                                <tr key={s.id} className="border-t border-background">
                                    <td className="px-4 py-3"><Link href={`/sales/${s.id}`} className="font-mono font-medium hover:underline">{s.receipt_no}</Link></td>
                                    <td className="px-4 py-3 text-ink-2">{s.sold_at}</td>
                                    <td className="px-4 py-3">{s.branch}</td>
                                    <td className="px-4 py-3">{s.cashier}</td>
                                    <td className="px-4 py-3">{s.payment_method === 'cash' ? 'Cash' : 'GCash'}</td>
                                    <td className="px-4 py-3 text-right font-semibold tabular">{peso(s.total)}</td>
                                    <td className="px-4 py-3">
                                        <div className="flex gap-1.5">
                                            {s.status === 'voided' ? <StatusChip tone="off">Voided</StatusChip> : <StatusChip tone="ok">Completed</StatusChip>}
                                            {s.is_paper && <StatusChip tone="info">From paper</StatusChip>}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                            {sales.data.length === 0 && <tr><td colSpan={7} className="px-4 py-10 text-center text-muted-foreground">No sales match.</td></tr>}
                        </tbody>
                    </table>
                </div>
                <Pager links={sales.links} />
            </div>
        </>
    );
}

SalesIndex.layout = { breadcrumbs: [{ title: 'Sales', href: '/sales' }] };
