import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { PageHeader } from '@/components/page-header';
import { Pager, type PageLink } from '@/components/pager';
import { Difference, type Movement } from '@/components/cash-difference';
import { StatusChip } from '@/components/status-chip';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { peso } from '@/lib/format';
import { cn } from '@/lib/utils';

type ShiftRow = { id: number; cashier: string; branch: string; opened_at: string; status: string; expected: number | null; counted: number | null; difference: number | null };
type Props = {
    shifts: { data: ShiftRow[]; links: PageLink[] };
    waitingCashOuts: Movement[];
    filters: { only: string | null; branch: number | null };
    branches: { id: number; name: string }[];
};

function CashOutCard({ m }: { m: Movement }) {
    const me = usePage().props.auth.user.id;
    const reject = useForm({ note: '' });
    const errors = usePage().props.errors as Record<string, string>;

    return (
        <div className="flex flex-wrap gap-4 border-t border-background p-4 first:border-0">
            {m.has_photo && (
                <a href={`/cash-outs/${m.id}/photo`} target="_blank" rel="noreferrer" className="shrink-0">
                    <img src={`/cash-outs/${m.id}/photo`} alt={`Receipt for ${m.reason}`} className="h-28 w-24 rounded-md border object-cover" />
                </a>
            )}
            <div className="flex min-w-0 flex-[1_1_240px] flex-col gap-1">
                <span className="font-display text-xl font-bold tabular">{peso(m.amount)}</span>
                <span className="text-sm">{m.reason} · paid to <strong>{m.paid_to}</strong></span>
                <span className="text-xs text-muted-foreground">Asked by {m.by}{m.branch ? `, ${m.branch}` : ''} · {m.at}</span>
            </div>
            {m.user_id === me ? (
                <span className="self-center text-sm text-muted-foreground">Someone else must approve your own cash out.</span>
            ) : (
                <div className="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                    <Input aria-label="Reason to reject" value={reject.data.note} onChange={(e) => reject.setData('note', e.target.value)} placeholder="Reason if rejecting" className="h-11 min-w-0 flex-1 sm:w-44" />
                    <Button variant="outline" className="h-11" onClick={() => reject.post(`/cash-outs/${m.id}/reject`, { preserveScroll: true })}>Reject</Button>
                    <Button variant="safety" className="h-11" onClick={() => router.post(`/cash-outs/${m.id}/approve`, {}, { preserveScroll: true })}>Approve</Button>
                </div>
            )}
            {(errors.cash_out || errors.note) && <p role="alert" className="w-full text-sm text-bad">{errors.cash_out || errors.note}</p>}
        </div>
    );
}

export default function ShiftsIndex({ shifts, waitingCashOuts, filters, branches }: Props) {
    const go = (next: Partial<Props['filters']>) => router.get('/shifts', { ...filters, ...next }, { preserveState: true, replace: true });

    return (
        <>
            <Head title="Shifts" />
            <div className="flex flex-col gap-5 p-4 md:p-7">
                <PageHeader title="Shifts and cash" eyebrow="Every difference stays on record. Nobody can clear it." />

                {waitingCashOuts.length > 0 && (
                    <section className="overflow-hidden rounded-xl border-2 border-safety bg-card">
                        <h2 className="px-4 pt-4 text-base font-bold">Cash outs waiting for approval</h2>
                        {waitingCashOuts.map((m) => <CashOutCard key={m.id} m={m} />)}
                    </section>
                )}

                <div className="flex flex-wrap gap-2.5">
                    <div role="group" aria-label="Show" className="inline-flex gap-0.5 rounded-lg bg-border p-0.5">
                        {[null, 'differences'].map((o) => (
                            <button key={o ?? 'all'} type="button" onClick={() => go({ only: o })} className={cn('h-10 rounded-md px-3.5 text-sm', filters.only === o ? 'bg-card font-semibold' : 'text-ink-2')}>
                                {o ? 'Only short or over' : 'All shifts'}
                            </button>
                        ))}
                    </div>
                    {branches.length > 0 && (
                        <select aria-label="Branch" value={filters.branch ?? ''} onChange={(e) => go({ branch: e.target.value ? Number(e.target.value) : null })} className="h-11 rounded-md border border-input bg-card px-3 text-sm">
                            <option value="">Both shops</option>
                            {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                        </select>
                    )}
                </div>

                <div className="overflow-x-auto rounded-xl border bg-card">
                    <table className="w-full min-w-[680px] text-sm">
                        <thead className="bg-surface-2 text-left text-[11px] tracking-[0.08em] text-muted-foreground uppercase">
                            <tr>
                                <th className="px-4 py-2.5 font-semibold">Shift</th>
                                <th className="px-4 py-2.5 font-semibold">Cashier</th>
                                <th className="px-4 py-2.5 text-right font-semibold">Expected</th>
                                <th className="px-4 py-2.5 text-right font-semibold">Counted</th>
                                <th className="px-4 py-2.5 font-semibold">Result</th>
                            </tr>
                        </thead>
                        <tbody>
                            {shifts.data.map((s) => (
                                <tr key={s.id} className={cn('border-t border-background', s.difference !== null && s.difference < 0 && 'bg-bad-bg/40')}>
                                    <td className="px-4 py-3"><Link href={`/shifts/${s.id}`} className="font-medium hover:underline">{s.opened_at}</Link></td>
                                    <td className="px-4 py-3">{s.cashier}<span className="block text-xs text-muted-foreground">{s.branch}</span></td>
                                    <td className="px-4 py-3 text-right tabular">{s.expected === null ? '—' : peso(s.expected)}</td>
                                    <td className="px-4 py-3 text-right tabular">{s.counted === null ? '—' : peso(s.counted)}</td>
                                    <td className="px-4 py-3"><Difference value={s.difference} /></td>
                                </tr>
                            ))}
                            {shifts.data.length === 0 && <tr><td colSpan={5} className="px-4 py-10 text-center text-muted-foreground">No shifts here.</td></tr>}
                        </tbody>
                    </table>
                </div>
                <Pager links={shifts.links} />
            </div>
        </>
    );
}

ShiftsIndex.layout = { breadcrumbs: [{ title: 'Shifts', href: '/shifts' }] };
