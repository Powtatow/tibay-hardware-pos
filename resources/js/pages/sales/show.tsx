import { Head, Link, useForm } from '@inertiajs/react';
import { PageHeader } from '@/components/page-header';
import { StatusChip } from '@/components/status-chip';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { peso, qty } from '@/lib/format';

type Props = {
    sale: {
        id: number; receipt_no: string; sold_at: string; branch: string; cashier: string;
        subtotal: number; discount_amount: number; discount_reason: string | null; total: number;
        payment_method: string; gcash_ref: string | null; has_gcash_photo: boolean; status: string; void_reason: string | null; is_paper: boolean;
        items: { id: number; name: string; unit_name: string; quantity: number; unit_price: number; line_total: number }[];
        returns: { id: number; status: string; refund_amount: number }[];
    };
    canVoid: boolean;
    canReturn: boolean;
    canAddGcashPhoto: boolean;
};

export default function SaleShow({ sale, canVoid, canReturn, canAddGcashPhoto }: Props) {
    const photo = useForm<{ photo: File | null }>({ photo: null });
    const form = useForm({ reason: '' });
    const errors = form.errors as Record<string, string>;

    return (
        <>
            <Head title={`Sale ${sale.receipt_no}`} />
            <div className="flex max-w-4xl flex-col gap-5 p-4 md:p-7">
                <PageHeader eyebrow={`${sale.branch} · ${sale.sold_at} · ${sale.cashier}`} title={`Sale ${sale.receipt_no}`}>
                    {sale.status === 'voided' ? <StatusChip tone="off">Voided</StatusChip> : <StatusChip tone="ok">Completed</StatusChip>}
                    {sale.is_paper && <StatusChip tone="info">From paper</StatusChip>}
                    <Button asChild variant="outline" className="h-11"><Link href={`/sales/${sale.id}/receipt`}>Receipt</Link></Button>
                    {canReturn && <Button asChild variant="outline" className="h-11"><Link href={`/returns/create?sale=${sale.id}`}>Start a return</Link></Button>}
                </PageHeader>

                {sale.void_reason && <p className="rounded-md bg-off-bg px-4 py-3 text-sm">Voided: {sale.void_reason}</p>}

                <div className="overflow-x-auto rounded-xl border bg-card">
                    <table className="w-full min-w-[520px] text-sm">
                        <thead className="text-left text-[11px] tracking-[0.08em] text-muted-foreground uppercase">
                            <tr>
                                <th className="px-4 py-2.5 font-semibold">Item</th>
                                <th className="px-4 py-2.5 text-right font-semibold">Quantity</th>
                                <th className="px-4 py-2.5 text-right font-semibold">Price</th>
                                <th className="px-4 py-2.5 text-right font-semibold">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            {sale.items.map((i) => (
                                <tr key={i.id} className="border-t border-background">
                                    <td className="px-4 py-3 font-semibold">{i.name}</td>
                                    <td className="px-4 py-3 text-right tabular">{qty(i.quantity)} {i.unit_name}</td>
                                    <td className="px-4 py-3 text-right tabular">{peso(i.unit_price)}</td>
                                    <td className="px-4 py-3 text-right font-semibold tabular">{peso(i.line_total)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    <div className="flex flex-col items-end gap-1 border-t border-background px-4 py-3 text-sm tabular">
                        <span>Subtotal {peso(sale.subtotal)}</span>
                        {sale.discount_amount > 0 && <span className="text-ok">Discount ({sale.discount_reason}) −{peso(sale.discount_amount)}</span>}
                        <span className="font-display text-2xl font-bold">{peso(sale.total)}</span>
                        <span className="text-muted-foreground">{sale.payment_method === 'cash' ? 'Cash' : `GCash · ${sale.gcash_ref}`}</span>
                    </div>
                </div>

                {sale.payment_method === 'gcash' && (sale.has_gcash_photo || canAddGcashPhoto) && (
                    <section className="flex flex-wrap items-center gap-4 rounded-xl border bg-card p-4">
                        {sale.has_gcash_photo ? (
                            <>
                                <a href={`/sales/${sale.id}/gcash-photo`} target="_blank" rel="noreferrer">
                                    <img src={`/sales/${sale.id}/gcash-photo`} alt="Customer's GCash screen" className="h-32 w-20 rounded-md border object-cover" />
                                </a>
                                <span className="text-sm text-muted-foreground">Photo of the customer's GCash screen. The real check is still Found / Not found in the shop's GCash app.</span>
                            </>
                        ) : (
                            <form className="flex flex-wrap items-center gap-2.5" onSubmit={(e) => { e.preventDefault(); photo.post(`/sales/${sale.id}/gcash-photo`, { forceFormData: true, preserveScroll: true }); }}>
                                <label htmlFor="gphoto" className="w-full text-sm font-semibold">Add a photo of the customer's GCash screen</label>
                                <input id="gphoto" type="file" accept="image/*" capture="environment" onChange={(e) => photo.setData('photo', e.target.files?.[0] ?? null)}
                                    className="text-sm file:mr-3 file:h-10 file:rounded-md file:border file:border-input file:bg-card file:px-3 file:text-sm" />
                                <Button type="submit" variant="outline" className="h-11" disabled={photo.processing || !photo.data.photo}>Save photo</Button>
                                {(photo.errors as Record<string, string>).photo && <p role="alert" className="w-full text-sm text-bad">{(photo.errors as Record<string, string>).photo}</p>}
                            </form>
                        )}
                    </section>
                )}

                {sale.returns.length > 0 && (
                    <section className="rounded-xl border bg-card p-4">
                        <h2 className="mb-2 text-base font-bold">Returns on this sale</h2>
                        <ul className="flex flex-col gap-1 text-sm">
                            {sale.returns.map((r) => (
                                <li key={r.id}><Link className="hover:underline" href={`/returns/${r.id}`}>RT-{String(r.id).padStart(4, '0')}</Link> · {r.status} · {peso(r.refund_amount)}</li>
                            ))}
                        </ul>
                    </section>
                )}

                {canVoid && (
                    <form
                        className="flex flex-col gap-2 rounded-xl border bg-card p-4"
                        onSubmit={(e) => { e.preventDefault(); form.post(`/sales/${sale.id}/void`); }}
                    >
                        <h2 className="text-base font-bold">Void this sale</h2>
                        <p className="text-sm text-muted-foreground">Only today's sales can be voided. Stock goes back and the sale stays in records as VOIDED.</p>
                        <div className="flex flex-wrap gap-2">
                            <label htmlFor="vreason" className="sr-only">Reason</label>
                            <Input id="vreason" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} placeholder="Reason, e.g. wrong item rung up" className="h-11 min-w-0 flex-1" />
                            <Button type="submit" variant="destructive" className="h-11" disabled={form.processing}>Void sale</Button>
                        </div>
                        {(errors.reason || errors.sale) && <p role="alert" className="text-sm text-bad">{errors.reason || errors.sale}</p>}
                    </form>
                )}
            </div>
        </>
    );
}

SaleShow.layout = { breadcrumbs: [{ title: 'Sales', href: '/sales' }] };
