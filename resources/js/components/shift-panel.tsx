import { useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { peso } from '@/lib/format';

export type OpenShift = { id: number; opened_at: string; opening_count: number; pondo: number; waitingCashOuts: number };

const field = 'flex flex-col gap-1.5';
const label = 'text-[13px] font-semibold';

/** Start shift / cash in / cash out / end shift, shown on the cashier screen. The end count is blind. */
export function ShiftPanel({ shift, pondo, branchId }: { shift: OpenShift | null; pondo: number; branchId: number }) {
    const errors = usePage().props.errors as Record<string, string>;
    const [panel, setPanel] = useState<'in' | 'out' | 'end' | null>(null);
    const start = useForm({ opening_count: '', branch_id: branchId });
    const cashIn = useForm({ amount: '', reason: '' });
    const cashOut = useForm<{ amount: string; reason: string; paid_to: string; photo: File | null }>({ amount: '', reason: '', paid_to: '', photo: null });
    const end = useForm({ counted: '' });
    const err = errors.shift || errors.opening_count || errors.amount || errors.photo || errors.paid_to || errors.counted;

    if (!shift) {
        return (
            <form
                className="flex flex-wrap items-end gap-3 rounded-xl border-2 border-safety bg-card p-4"
                onSubmit={(e) => { e.preventDefault(); start.post('/shifts'); }}
            >
                <div className="flex min-w-0 flex-[1_1_240px] flex-col gap-0.5">
                    <span className="text-base font-bold">Start your shift</span>
                    <span className="text-[13px] text-muted-foreground">Count the pondo in your drawer first. It should be {peso(pondo)}.</span>
                </div>
                <div className={field}>
                    <label htmlFor="opening" className={label}>Pondo counted (₱)</label>
                    <Input id="opening" inputMode="decimal" value={start.data.opening_count} onChange={(e) => start.setData('opening_count', e.target.value)} className="h-11 w-36 tabular" />
                </div>
                <Button type="submit" variant="safety" className="h-11" disabled={start.processing || !start.data.opening_count}>Start shift</Button>
                {err && <p role="alert" className="w-full text-sm text-bad">{err}</p>}
            </form>
        );
    }

    const toggle = (p: typeof panel) => setPanel(panel === p ? null : p);

    return (
        <section aria-label="Your shift" className="flex flex-col gap-3 rounded-xl border bg-card p-3.5">
            <div className="flex flex-wrap items-center gap-2">
                <span className="min-w-0 flex-[1_1_200px] text-sm">
                    <span className="font-semibold">Shift open since {shift.opened_at}</span>
                    <span className="text-muted-foreground"> · started with {peso(shift.opening_count)}</span>
                    {shift.waitingCashOuts > 0 && <span className="text-warn"> · {shift.waitingCashOuts} cash out waiting for approval</span>}
                </span>
                <Button variant={panel === 'in' ? 'default' : 'outline'} className="h-10" onClick={() => toggle('in')}>Cash in</Button>
                <Button variant={panel === 'out' ? 'default' : 'outline'} className="h-10" onClick={() => toggle('out')}>Cash out</Button>
                <Button variant={panel === 'end' ? 'default' : 'outline'} className="h-10" onClick={() => toggle('end')}>End shift</Button>
            </div>

            {panel === 'in' && (
                <form className="flex flex-wrap items-end gap-2.5 border-t border-background pt-3" onSubmit={(e) => { e.preventDefault(); cashIn.post(`/shifts/${shift.id}/cash-in`, { onSuccess: () => { cashIn.reset(); setPanel(null); } }); }}>
                    <div className={field}><label htmlFor="in-amt" className={label}>Amount (₱)</label><Input id="in-amt" inputMode="decimal" value={cashIn.data.amount} onChange={(e) => cashIn.setData('amount', e.target.value)} className="h-11 w-32 tabular" /></div>
                    <div className={`${field} min-w-0 flex-1`}><label htmlFor="in-reason" className={label}>Reason</label><Input id="in-reason" value={cashIn.data.reason} onChange={(e) => cashIn.setData('reason', e.target.value)} placeholder="e.g. extra coins from the owner" className="h-11" /></div>
                    <Button type="submit" className="h-11" disabled={cashIn.processing}>Save cash in</Button>
                </form>
            )}

            {panel === 'out' && (
                <form className="grid gap-2.5 border-t border-background pt-3 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); cashOut.post(`/shifts/${shift.id}/cash-out`, { forceFormData: true, onSuccess: () => { cashOut.reset(); setPanel(null); } }); }}>
                    <p className="text-[13px] text-muted-foreground sm:col-span-2">Don't hand over the money until a manager or the owner approves it.</p>
                    <div className={field}><label htmlFor="out-amt" className={label}>Amount (₱)</label><Input id="out-amt" inputMode="decimal" value={cashOut.data.amount} onChange={(e) => cashOut.setData('amount', e.target.value)} className="h-11 tabular" /></div>
                    <div className={field}><label htmlFor="out-to" className={label}>Who gets the money</label><Input id="out-to" value={cashOut.data.paid_to} onChange={(e) => cashOut.setData('paid_to', e.target.value)} placeholder="e.g. Driver Juan, XYZ Supplier" className="h-11" /></div>
                    <div className={field}><label htmlFor="out-reason" className={label}>Reason</label><Input id="out-reason" value={cashOut.data.reason} onChange={(e) => cashOut.setData('reason', e.target.value)} placeholder="e.g. delivery fee" className="h-11" /></div>
                    <div className={field}>
                        <label htmlFor="out-photo" className={label}>Photo of the receipt</label>
                        <input id="out-photo" type="file" accept="image/*" capture="environment" onChange={(e) => cashOut.setData('photo', e.target.files?.[0] ?? null)} className="h-11 text-sm file:mr-3 file:h-10 file:rounded-md file:border file:border-input file:bg-card file:px-3 file:text-sm" />
                    </div>
                    <Button type="submit" className="h-11 w-fit" disabled={cashOut.processing || !cashOut.data.photo}>Send for approval</Button>
                </form>
            )}

            {panel === 'end' && (
                <form className="flex flex-wrap items-end gap-2.5 border-t border-background pt-3" onSubmit={(e) => { e.preventDefault(); end.post(`/shifts/${shift.id}/close`); }}>
                    <p className="w-full text-[13px] text-muted-foreground">Count all the cash in your drawer, including the pondo. You can only enter it once.</p>
                    <div className={field}><label htmlFor="counted" className={label}>Cash counted (₱)</label><Input id="counted" inputMode="decimal" value={end.data.counted} onChange={(e) => end.setData('counted', e.target.value)} className="h-11 w-40 tabular" /></div>
                    <Button type="submit" variant="safety" className="h-11" disabled={end.processing || !end.data.counted}>End shift</Button>
                </form>
            )}
            {err && <p role="alert" className="text-sm text-bad">{err}</p>}
        </section>
    );
}
