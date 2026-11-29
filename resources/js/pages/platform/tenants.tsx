import { Pagination } from '@/components/catalog/pagination';
import { formatDate } from '@/components/platform/format-date';
import { StatusBadge } from '@/components/platform/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import PlatformLayout from '@/layouts/platform/layout';
import type { PlatformTenantPage } from '@/types/platform';
import { Link, router, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface Props {
    tenants: PlatformTenantPage;
    filters: { search: string };
}

export default function PlatformTenants({ tenants, filters }: Props) {
    const { data, setData, get, processing } = useForm({ search: filters.search });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        get(route('platform.tenants.index'), { preserveState: true, preserveScroll: true });
    };

    return (
        <PlatformLayout title="Tenant" description="Daftar usaha yang terdaftar pada platform">
            <form onSubmit={submit} className="flex flex-wrap items-end gap-3">
                <div className="grid min-w-64 flex-1 gap-2">
                    <label htmlFor="search" className="text-sm font-medium">
                        Cari nama atau slug
                    </label>
                    <Input id="search" value={data.search} onChange={(e) => setData('search', e.target.value)} placeholder="Nama usaha" />
                </div>
                <Button type="submit" disabled={processing}>
                    Cari
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    onClick={() => router.get(route('platform.tenants.index'), { search: '' }, { preserveState: true })}
                >
                    Reset
                </Button>
            </form>

            <div className="overflow-x-auto rounded-md border">
                <table className="w-full min-w-[640px] text-left text-sm">
                    <thead className="bg-muted/50">
                        <tr>
                            <th className="p-3 font-medium">Usaha</th>
                            <th className="p-3 font-medium">Paket</th>
                            <th className="p-3 font-medium">Status langganan</th>
                            <th className="p-3 font-medium">Status tenant</th>
                            <th className="p-3 font-medium">Dibuat</th>
                        </tr>
                    </thead>
                    <tbody>
                        {tenants.data.length === 0 ? (
                            <tr>
                                <td colSpan={5} className="text-muted-foreground p-6 text-center">
                                    Tidak ada tenant yang cocok.
                                </td>
                            </tr>
                        ) : (
                            tenants.data.map((tenant) => (
                                <tr key={tenant.id} className="border-t align-middle">
                                    <td className="p-3">
                                        <Link href={route('platform.tenants.show', tenant.id)} className="font-medium underline">
                                            {tenant.name}
                                        </Link>
                                        <span className="text-muted-foreground block text-xs">{tenant.slug}</span>
                                    </td>
                                    <td className="p-3">{tenant.subscription?.plan?.name ?? '—'}</td>
                                    <td className="p-3">{tenant.subscription ? <StatusBadge status={tenant.subscription.status} /> : '—'}</td>
                                    <td className="p-3">
                                        <StatusBadge status={tenant.status} />
                                    </td>
                                    <td className="text-muted-foreground p-3">{formatDate(tenant.created_at)}</td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </div>
            <Pagination links={tenants.links} />
        </PlatformLayout>
    );
}
