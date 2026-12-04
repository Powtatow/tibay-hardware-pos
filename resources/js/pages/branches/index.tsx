import { Head, useForm } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Props = { branches: { id: number; name: string; pondo: string }[] };

export default function Branches({ branches }: Props) {
    const form = useForm<{ pondo: Record<number, string> }>({ pondo: Object.fromEntries(branches.map((b) => [b.id, b.pondo])) });
    const errors = form.errors as Record<string, string>;

    return (
        <>
            <Head title="Branches" />
            <form className="flex max-w-xl flex-col gap-5 p-4 md:p-7" onSubmit={(e) => { e.preventDefault(); form.put('/branches'); }}>
                <PageHeader title="Branches" eyebrow="Pondo is the change money that stays in each drawer. Cashiers count it when they start a shift." />
                <section className="flex flex-col gap-4 rounded-xl border bg-card p-5">
                    {branches.map((b) => (
                        <div key={b.id} className="flex flex-col gap-1.5">
                            <label htmlFor={`pondo-${b.id}`} className="text-sm font-semibold">{b.name} pondo (₱)</label>
                            <Input id={`pondo-${b.id}`} inputMode="decimal" value={form.data.pondo[b.id]} onChange={(e) => form.setData('pondo', { ...form.data.pondo, [b.id]: e.target.value })} className="h-11 w-40 tabular" />
                            <InputError message={errors[`pondo.${b.id}`]} />
                        </div>
                    ))}
                </section>
                <Button type="submit" variant="safety" className="h-12 w-fit px-6" disabled={form.processing}>Save</Button>
            </form>
        </>
    );
}

Branches.layout = { breadcrumbs: [{ title: 'Branches', href: '/branches' }] };
