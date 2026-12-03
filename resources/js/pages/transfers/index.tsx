import { Head, Link } from '@inertiajs/react';
import { PageHeader } from '@/components/page-header';
import { StatusChip } from '@/components/status-chip';
import { Button } from '@/components/ui/button';
import { transferLabel, transferTone } from '@/lib/transfers';

type Row = { id: number; code: string; from: string; to: string; incoming: boolean; items_count: number; status: string; sent_at: string };

export default function TransfersIndex({ transfers }: { transfers: Row[] }) {
    return (
        <>
            <Head title="Transfers" />
            <div className="flex max-w-3xl flex-col gap-5 p-4 md:p-7">
                <PageHeader title="Transfers">
                    <Button asChild variant="safety" className="h-11"><Link href="/transfers/create">Send stock</Link></Button>
                </PageHeader>
                <div className="overflow-hidden rounded-xl border bg-card">
                    {transfers.map((t) => (
                        <Link key={t.id} href={`/transfers/${t.id}`}
                            className={`flex flex-col gap-1 border-b border-background px-4 py-3.5 last:border-0 hover:bg-surface-2 ${t.status === 'in_transit' && t.incoming ? 'bg-safety/10' : ''}`}>
                            <div className="flex justify-between gap-2"><span className="font-mono font-medium">{t.code}</span><StatusChip tone={transferTone[t.status]}>{transferLabel[t.status]}</StatusChip></div>
                            <span className="text-[13px] text-ink-2">{t.from} to {t.to} · {t.items_count} {t.items_count === 1 ? 'item' : 'items'} · {t.sent_at}</span>
                        </Link>
                    ))}
                    {transfers.length === 0 && <p className="px-4 py-10 text-center text-muted-foreground">No transfers yet.</p>}
                </div>
            </div>
        </>
    );
}

TransfersIndex.layout = { breadcrumbs: [{ title: 'Transfers', href: '/transfers' }] };
