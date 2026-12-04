import { Head, Link, useForm } from '@inertiajs/react';
import { PageHeader } from '@/components/page-header';
import { StatusChip } from '@/components/status-chip';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { peso } from '@/lib/format';
import { cn } from '@/lib/utils';
import { Difference, type Movement } from '@/components/cash-difference';

type Props = {
    shift: {
        id: number; cashier: string; branch: string; status: string; opened_at: string; closed_at: string | null;
        expected_pondo: number; opening_count: number; expected: number; counted: number | null; difference: number | null;
        cash_sales: number; gcash_sales: number; cash_refunds: number;
        sales: { id: number; receipt_no: string; at: string; total: number; method: string; status: string; gcash_ref: string | null; gcash_check: string | null; has_photo: boolean }[];
        movements: Movement[];
        notes: { note: string; by: string; at: string }[];
    };
    canNote: boolean;
    canSeePhotos: boolean;
};

const Line = ({ label, value, strong }: { label: string; value: string; strong?: boolean }) => (
    <div className={cn('flex justify-between gap-3 border-t border-background py-2 text-sm', strong && 'font-semibold')}><span>{label}</span><span className="tabular">{value}</span></div>
);

export default function ShiftShow({ shift: s, canNote, canSeePhotos }: Props) {
    const note = useForm({ note: '' });
    const approvedIn = s.movements.filter((m) => m.type === 'in' && m.status === 'approved').reduce((t, m) => t + m.amount, 0);
    const approvedOut = s.movements.filter((m) => m.type === 'out' && m.status === 'approved').reduce((t, m) => t + m.amount, 0);
    const big = s.difference === null ? null : s.difference === 0 ? 'Exact' : s.difference < 0 ? `Short ${peso(-s.difference)}` : `Over ${peso(s.difference)}`;

    return (
        <>
            <Head title="Shift" />
            <div className="flex max-w-4xl flex-col gap-5 p-4 md:p-7">
                <PageHeader title={`${s.cashier} · ${s.branch}`} eyebrow={`${s.opened_at}${s.closed_at ? ` to ${s.closed_at}` : ' · still open'}`}>
                    <Difference value={s.difference} />
                </PageHeader>

                {big && (
                    <section className={cn('rounded-xl p-5 text-center', s.difference === 0 ? 'bg-ok-bg text-ok' : s.difference! < 0 ? 'bg-bad-bg text-bad' : 'bg-warn-bg text-warn')}>
                        <div className="font-display text-4xl font-extrabold tabular">{big}</div>
                        <div className="text-sm">Counted {peso(s.counted ?? 0)} · expected {peso(s.expected)}</div>
                    </section>
                )}

                <div className="flex flex-wrap items-start gap-5">
                    <section className="min-w-0 flex-[1_1_320px] rounded-xl border bg-card px-4 pt-3 pb-1">
                        <h2 className="mb-1 text-base font-bold">Cash drawer</h2>
                        <Line label={`Pondo counted at start (set: ${peso(s.expected_pondo)})`} value={peso(s.opening_count)} />
                        <Line label="+ Cash sales" value={peso(s.cash_sales)} />
                        <Line label="− Cash refunds" value={peso(s.cash_refunds)} />
                        <Line label="− Cash out (approved)" value={peso(approvedOut)} />
                        <Line label="+ Cash in" value={peso(approvedIn)} />
                        <Line label="Expected in drawer" value={peso(s.expected)} strong />
                        {s.counted !== null && <Line label="Counted at end" value={peso(s.counted)} strong />}
                        {s.opening_count !== s.expected_pondo && (
                            <p className="py-2 text-xs text-warn">Pondo at start was {peso(Math.abs(s.opening_count - s.expected_pondo))} {s.opening_count < s.expected_pondo ? 'short' : 'over'} of the set amount.</p>
                        )}
                    </section>
                    <section className="min-w-0 flex-[1_1_280px] rounded-xl border bg-card px-4 pt-3 pb-1">
                        <h2 className="mb-1 text-base font-bold">GCash (not in the drawer)</h2>
                        <Line label="GCash sales" value={peso(s.gcash_sales)} strong />
                        {s.sales.filter((x) => x.method === 'gcash' && x.status === 'completed').map((x) => (
                            <div key={x.id} className="flex items-center justify-between gap-2 border-t border-background py-2 text-sm">
                                <span>{x.has_photo && <a href={`/sales/${x.id}/gcash-photo`} target="_blank" rel="noreferrer" className="mr-1.5 underline">photo</a>}<span className="font-mono">{x.gcash_ref}</span> · {peso(x.total)}</span>
                                {x.gcash_check === 'found' ? <StatusChip tone="ok">Found</StatusChip> : x.gcash_check === 'not_found' ? <StatusChip tone="bad">Not found</StatusChip> : <StatusChip tone="warn">Not checked</StatusChip>}
                            </div>
                        ))}
                        <Link href="/gcash" className="block py-2 text-sm hover:underline">Check GCash payments</Link>
                    </section>
                </div>

                {s.movements.length > 0 && (
                    <section className="rounded-xl border bg-card px-4 py-3">
                        <h2 className="mb-1 text-base font-bold">Cash in and out</h2>
                        {s.movements.map((m) => (
                            <div key={m.id} className="flex flex-wrap items-center gap-3 border-t border-background py-2.5 text-sm">
                                {m.has_photo && canSeePhotos && <a href={`/cash-outs/${m.id}/photo`} target="_blank" rel="noreferrer"><img src={`/cash-outs/${m.id}/photo`} alt="Receipt" className="h-12 w-10 rounded border object-cover" /></a>}
                                <span className="min-w-0 flex-1">{m.type === 'in' ? 'Cash in' : 'Cash out'} · {m.reason}{m.paid_to ? ` · to ${m.paid_to}` : ''}<span className="block text-xs text-muted-foreground">{m.at}{m.decision_note ? ` · ${m.decision_note}` : ''}</span></span>
                                <span className="font-semibold tabular">{m.type === 'in' ? '+' : '−'}{peso(m.amount)}</span>
                                <StatusChip tone={m.status === 'approved' ? 'ok' : m.status === 'rejected' ? 'off' : 'warn'}>{m.status === 'waiting' ? 'Waiting' : m.status === 'approved' ? 'Approved' : 'Rejected'}</StatusChip>
                            </div>
                        ))}
                    </section>
                )}

                {(s.notes.length > 0 || canNote) && (
                    <section className="flex flex-col gap-2 rounded-xl border bg-card p-4">
                        <h2 className="text-base font-bold">Owner notes</h2>
                        {s.notes.map((n, i) => <p key={i} className="text-sm">{n.note} <span className="text-xs text-muted-foreground">· {n.by}, {n.at}</span></p>)}
                        {canNote && (
                            <form className="flex gap-2" onSubmit={(e) => { e.preventDefault(); note.post(`/shifts/${s.id}/notes`, { onSuccess: () => note.reset(), preserveScroll: true }); }}>
                                <Input aria-label="Note" value={note.data.note} onChange={(e) => note.setData('note', e.target.value)} placeholder="e.g. Cashier paid back ₱200 on 5 Dec" className="h-11 min-w-0 flex-1" />
                                <Button type="submit" variant="outline" className="h-11" disabled={note.processing || !note.data.note}>Add note</Button>
                            </form>
                        )}
                        <p className="text-xs text-muted-foreground">Notes don't change the result. The difference stays on record.</p>
                    </section>
                )}
            </div>
        </>
    );
}

ShiftShow.layout = { breadcrumbs: [{ title: 'Shifts', href: '/shifts' }] };
