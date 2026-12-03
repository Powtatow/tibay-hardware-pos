import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { PageHeader } from '@/components/page-header';
import { StatusChip } from '@/components/status-chip';
import { Button } from '@/components/ui/button';
import { qty } from '@/lib/format';
import { transferLabel, transferTone } from '@/lib/transfers';
import { cn } from '@/lib/utils';

type Props = {
    transfer: {
        id: number; code: string; from: string; to: string; status: string; sent_at: string; sender: string;
        received_at: string | null; cancelled_at: string | null;
        items: { name: string; base_unit: string; quantity: number; to_now: number }[];
    };
    canReceive: boolean;
    canCancel: boolean;
};

export default function TransferShow({ transfer: t, canReceive, canCancel }: Props) {
    const errors = usePage().props.errors as Record<string, string>;
    const [busy, setBusy] = useState(false);
    const act = (what: 'receive' | 'cancel') => {
        setBusy(true);
        router.post(`/transfers/${t.id}/${what}`, {}, { onFinish: () => setBusy(false) });
    };
    const steps = [
        { label: '1. Sent', note: `${t.sent_at} · ${t.sender}, ${t.from}. Stock left ${t.from}.`, done: true },
        { label: '2. On the way', note: 'Not counted in either shop yet.', done: t.status !== 'cancelled' },
        { label: t.status === 'cancelled' ? '3. Cancelled' : '3. Received', note: t.status === 'received' ? `${t.received_at}. Stock added to ${t.to}.` : t.status === 'cancelled' ? `${t.cancelled_at}. Stock went back to ${t.from}.` : `Stock is added to ${t.to} when Receive is pressed.`, done: t.status !== 'in_transit' },
    ];
    const pending = t.status === 'in_transit';

    return (
        <>
            <Head title={`Transfer ${t.code}`} />
            <div className="flex max-w-4xl flex-col gap-5 p-4 md:p-7">
                <PageHeader title={`${t.code} · ${t.from} to ${t.to}`}>
                    <StatusChip tone={transferTone[t.status]}>{transferLabel[t.status]}</StatusChip>
                </PageHeader>
                <section className="overflow-hidden rounded-xl border bg-card">
                    <ol className="grid gap-2 border-b border-background p-5 sm:grid-cols-3">
                        {steps.map((s, i) => (
                            <li key={i} className="flex flex-col gap-1.5">
                                <span className={cn('h-1.5 rounded-full', s.done ? (i === 1 && pending ? 'bg-safety' : 'bg-primary') : 'bg-border')} />
                                <span className={cn('font-semibold', !s.done && 'text-muted-foreground')}>{s.label}</span>
                                <span className="text-xs text-muted-foreground">{s.note}</span>
                            </li>
                        ))}
                    </ol>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[460px] text-sm">
                            <thead className="text-left text-[11px] tracking-[0.08em] text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-2.5 font-semibold">Item</th>
                                    <th className="px-4 py-2.5 text-right font-semibold">Quantity</th>
                                    {pending && <th className="px-4 py-2.5 text-right font-semibold">{t.to} now</th>}
                                    {pending && <th className="px-4 py-2.5 text-right font-semibold">After receive</th>}
                                </tr>
                            </thead>
                            <tbody>
                                {t.items.map((i, n) => (
                                    <tr key={n} className="border-t border-background">
                                        <td className="px-4 py-3 font-semibold">{i.name}</td>
                                        <td className="px-4 py-3 text-right tabular">{qty(i.quantity)} {i.base_unit}</td>
                                        {pending && <td className="px-4 py-3 text-right tabular">{qty(i.to_now)}</td>}
                                        {pending && <td className="px-4 py-3 text-right font-semibold tabular">{qty(i.to_now + i.quantity)}</td>}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    {(canReceive || canCancel) && (
                        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-background px-5 py-4">
                            <span className="flex-[1_1_260px] text-[13px] text-muted-foreground">{canReceive ? 'Count everything that arrived first. This version receives the full amount only.' : 'You can cancel while it is still on the way. Stock goes back to your branch.'}</span>
                            <div className="flex gap-2">
                                {canCancel && <Button variant="outline" className="h-12" disabled={busy} onClick={() => act('cancel')}>Cancel transfer</Button>}
                                {canReceive && <Button variant="safety" className="h-12 px-5" disabled={busy} onClick={() => act('receive')}>Receive all {t.items.length} {t.items.length === 1 ? 'item' : 'items'}</Button>}
                            </div>
                        </div>
                    )}
                </section>
                {errors.transfer && <p role="alert" className="rounded-md bg-bad-bg px-3 py-2 text-sm text-bad">{errors.transfer}</p>}
            </div>
        </>
    );
}

TransferShow.layout = { breadcrumbs: [{ title: 'Transfers', href: '/transfers' }] };
