import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { peso, qty } from '@/lib/format';

type Props = {
    sale: {
        id: number;
        receipt_no: string;
        subtotal: number;
        discount_amount: number;
        discount_reason: string | null;
        total: number;
        payment_method: 'cash' | 'gcash';
        cash_given: number | null;
        change: number | null;
        gcash_ref: string | null;
        status: 'completed' | 'voided';
        is_paper: boolean;
        sold_at: string;
        cashier: string;
        branch: { name: string; address: string | null; phone: string | null };
        items: { name: string; unit_name: string; quantity: number; unit_price: number; line_total: number }[];
    };
};

const Row = ({ label, value, strong }: { label: string; value: string; strong?: boolean }) => (
    <div className={strong ? 'flex justify-between pt-1 text-base font-bold' : 'flex justify-between'}>
        <span>{label}</span>
        <span>{value}</span>
    </div>
);

/** Print-friendly receipt. Paper stays white in dark mode. */
export default function Receipt({ sale }: Props) {
    const plain = (c: number) => peso(c).replace('₱', '');

    return (
        <>
            <Head title={`Receipt ${sale.receipt_no}`} />
            <main className="flex min-h-screen flex-col items-center gap-4 bg-background px-4 py-6 print:block print:bg-white print:p-0">
                <div className="flex w-full max-w-[340px] gap-2 print:hidden">
                    <Button variant="safety" className="h-11 flex-1" onClick={() => window.print()}>Print receipt</Button>
                    <Button asChild variant="outline" className="h-11 flex-1"><Link href="/pos">New sale</Link></Button>
                </div>

                <article className="flex w-full max-w-[340px] flex-col gap-3.5 border border-[#dcdfd8] bg-white px-5 py-6 font-mono text-xs leading-normal text-[#1b1f23] tabular print:max-w-none print:border-0">
                    <header className="flex flex-col items-center gap-0.5 text-center">
                        <span className="font-display text-lg font-extrabold tracking-[0.08em]">TIBAY HARDWARE</span>
                        <span>{sale.branch.name} Branch</span>
                        <span>{[sale.branch.address, sale.branch.phone].filter(Boolean).join(' · ')}</span>
                    </header>
                    <hr className="border-dashed border-[#9aa19a]" />
                    <div className="flex flex-col gap-0.5">
                        <Row label="Receipt" value={sale.receipt_no} />
                        <Row label="Date" value={sale.sold_at} />
                        <Row label="Cashier" value={sale.cashier} />
                        {sale.is_paper && <Row label="Note" value="From paper" />}
                        {sale.status === 'voided' && <Row label="Status" value="VOIDED" strong />}
                    </div>
                    <hr className="border-dashed border-[#9aa19a]" />
                    <div className="flex flex-col gap-2">
                        {sale.items.map((i, n) => (
                            <div key={n}>
                                <div>{i.name}</div>
                                <div className="flex justify-between text-[#3b434c]">
                                    <span>{qty(i.quantity)} {i.unit_name} × {plain(i.unit_price)}</span>
                                    <span className="text-[#1b1f23]">{plain(i.line_total)}</span>
                                </div>
                            </div>
                        ))}
                    </div>
                    <hr className="border-dashed border-[#9aa19a]" />
                    <div className="flex flex-col gap-0.5">
                        <Row label="Subtotal" value={plain(sale.subtotal)} />
                        {sale.discount_amount > 0 && <Row label={`Discount (${sale.discount_reason})`} value={`-${plain(sale.discount_amount)}`} />}
                        <Row label="TOTAL" value={peso(sale.total)} strong />
                        {sale.payment_method === 'cash' ? (
                            <>
                                <Row label="Cash" value={plain(sale.cash_given ?? 0)} />
                                <Row label="Change" value={plain(sale.change ?? 0)} />
                            </>
                        ) : (
                            <Row label="GCash ref" value={sale.gcash_ref ?? ''} />
                        )}
                    </div>
                    <hr className="border-dashed border-[#9aa19a]" />
                    <footer className="flex flex-col gap-1 text-center">
                        <span>Returns within 7 days with this receipt.</span>
                        <span className="font-bold">THIS IS NOT AN OFFICIAL RECEIPT</span>
                        <span>Salamat po!</span>
                    </footer>
                </article>
            </main>
        </>
    );
}
