import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { StatusChip } from '@/components/status-chip';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type UserRow = { id: number; name: string; email: string; role: 'owner' | 'manager' | 'cashier'; branch_id: number | null; branch: string | null; active: boolean };
type Props = { users: UserRow[]; branches: { id: number; name: string }[] };
type FormData = { name: string; email: string; role: string; branch_id: number | null; active: boolean; password: string };

const roleLabel = { owner: 'Owner', manager: 'Manager', cashier: 'Cashier' };

function UserForm({ user, branches, onDone }: { user: UserRow | null; branches: Props['branches']; onDone: () => void }) {
    const form = useForm<FormData>({
        name: user?.name ?? '', email: user?.email ?? '', role: user?.role ?? 'cashier',
        branch_id: user?.branch_id ?? branches[0]?.id ?? null, active: user?.active ?? true, password: '',
    });
    const { data, setData, errors } = form;
    const submit = () => (user ? form.put(`/users/${user.id}`, { onSuccess: onDone }) : form.post('/users', { onSuccess: onDone }));
    const select = 'h-11 rounded-md border border-input bg-card px-3 text-sm';
    const id = (k: string) => `${user?.id ?? 'new'}-${k}`;

    return (
        <form className="grid gap-3 rounded-xl border bg-card p-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); submit(); }}>
            <div className="flex flex-col gap-1.5"><label htmlFor={id('name')} className="text-sm font-semibold">Name</label><Input id={id('name')} value={data.name} onChange={(e) => setData('name', e.target.value)} className="h-11" /><InputError message={errors.name} /></div>
            <div className="flex flex-col gap-1.5"><label htmlFor={id('email')} className="text-sm font-semibold">Email</label><Input id={id('email')} type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} className="h-11" /><InputError message={errors.email} /></div>
            <div className="flex flex-col gap-1.5">
                <label htmlFor={id('role')} className="text-sm font-semibold">Job</label>
                <select id={id('role')} value={data.role} onChange={(e) => setData('role', e.target.value)} className={select}>
                    <option value="cashier">Cashier (sells only)</option>
                    <option value="manager">Manager (runs one branch)</option>
                    <option value="owner">Owner (sees everything)</option>
                </select>
            </div>
            {data.role !== 'owner' && (
                <div className="flex flex-col gap-1.5">
                    <label htmlFor={id('branch')} className="text-sm font-semibold">Branch</label>
                    <select id={id('branch')} value={data.branch_id ?? ''} onChange={(e) => setData('branch_id', e.target.value ? Number(e.target.value) : null)} className={select}>
                        {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                    </select>
                    <InputError message={errors.branch_id} />
                </div>
            )}
            <div className="flex flex-col gap-1.5">
                <label htmlFor={id('pw')} className="text-sm font-semibold">{user ? 'New password (leave empty to keep)' : 'Temporary password'}</label>
                <Input id={id('pw')} type="text" autoComplete="new-password" value={data.password} onChange={(e) => setData('password', e.target.value)} className="h-11" />
                <InputError message={errors.password} />
            </div>
            {user && (
                <label className="flex items-center gap-2 self-end pb-3 text-sm">
                    <input type="checkbox" checked={data.active} onChange={(e) => setData('active', e.target.checked)} className="size-4" /> Account is on
                </label>
            )}
            <InputError message={errors.active} className="sm:col-span-2" />
            <div className="flex gap-2 sm:col-span-2">
                <Button type="submit" variant="safety" className="h-11" disabled={form.processing}>{user ? 'Save' : 'Add user'}</Button>
                <Button type="button" variant="outline" className="h-11" onClick={onDone}>Cancel</Button>
            </div>
        </form>
    );
}

export default function Users({ users, branches }: Props) {
    const [editing, setEditing] = useState<number | 'new' | null>(null);

    return (
        <>
            <Head title="Users" />
            <div className="flex max-w-4xl flex-col gap-5 p-4 md:p-7">
                <PageHeader title="Users" eyebrow="Turn people off instead of deleting them, so old records keep their names">
                    {editing !== 'new' && <Button variant="safety" className="h-11" onClick={() => setEditing('new')}>Add user</Button>}
                </PageHeader>
                {editing === 'new' && <UserForm user={null} branches={branches} onDone={() => setEditing(null)} />}
                <div className="flex flex-col overflow-hidden rounded-xl border bg-card">
                    {users.map((u) => (
                        <div key={u.id} className="border-b border-background last:border-0">
                            <div className="flex flex-wrap items-center gap-3 px-4 py-3">
                                <div className="min-w-0 flex-[1_1_220px]">
                                    <div className="font-semibold">{u.name}</div>
                                    <div className="truncate text-xs text-muted-foreground">{u.email}</div>
                                </div>
                                <span className="text-sm">{roleLabel[u.role]}{u.branch ? ` · ${u.branch}` : ''}</span>
                                {u.active ? <StatusChip tone="ok">On</StatusChip> : <StatusChip tone="off">Turned off</StatusChip>}
                                <Button variant="outline" className="h-10" onClick={() => setEditing(editing === u.id ? null : u.id)}>Edit</Button>
                            </div>
                            {editing === u.id && <div className="px-4 pb-4"><UserForm user={u} branches={branches} onDone={() => setEditing(null)} /></div>}
                        </div>
                    ))}
                </div>
            </div>
        </>
    );
}

Users.layout = { breadcrumbs: [{ title: 'Users', href: '/users' }] };
