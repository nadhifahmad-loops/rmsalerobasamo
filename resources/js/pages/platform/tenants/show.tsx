import { formatDate } from '@/components/platform/format-date';
import { StatusBadge } from '@/components/platform/status-badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import PlatformLayout from '@/layouts/platform/layout';
import { formatRupiah } from '@/lib/format';
import type { PlatformTenant, SubscriptionInvoice } from '@/types/platform';
import { Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface Props {
    tenant: PlatformTenant;
    subscription: {
        status: string;
        plan?: { name: string; price: number } | null;
        trial_ends_at: string | null;
        current_period_end: string | null;
        grandfathered: boolean;
    } | null;
    invoices: SubscriptionInvoice[];
}

export default function PlatformTenantDetail({ tenant, subscription, invoices }: Props) {
    const { data, setData, patch, processing } = useForm<{ status: string }>({ status: tenant.status });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        patch(route('platform.tenants.status', tenant.id), { preserveScroll: true });
    };

    return (
        <PlatformLayout title={tenant.name} description={tenant.slug}>
            <div className="grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Data tenant</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-2 text-sm">
                        <p>
                            <span className="text-muted-foreground">Email: </span>
                            {tenant.email ?? '—'}
                        </p>
                        <p>
                            <span className="text-muted-foreground">Telepon: </span>
                            {tenant.phone ?? '—'}
                        </p>
                        <p>
                            <span className="text-muted-foreground">Bergabung: </span>
                            {formatDate(tenant.created_at)}
                        </p>
                        <form onSubmit={submit} className="mt-4 grid gap-2 border-t pt-4">
                            <Label htmlFor="tenant-status">Status tenant</Label>
                            <div className="flex gap-2">
                                <Select value={data.status} onValueChange={(value) => setData('status', value)}>
                                    <SelectTrigger id="tenant-status" className="w-48">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="active">Aktif</SelectItem>
                                        <SelectItem value="suspended">Ditangguhkan</SelectItem>
                                        <SelectItem value="inactive">Nonaktif</SelectItem>
                                    </SelectContent>
                                </Select>
                                <Button type="submit" disabled={processing || data.status === tenant.status}>
                                    Simpan
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Langganan</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-2 text-sm">
                        {subscription === null ? (
                            <p className="text-muted-foreground">Tenant ini tidak memiliki subscription.</p>
                        ) : (
                            <>
                                <p>
                                    <span className="text-muted-foreground">Paket: </span>
                                    {subscription.plan?.name ?? '—'}
                                </p>
                                <p>
                                    <span className="text-muted-foreground">Harga: </span>
                                    {formatRupiah(subscription.plan?.price ?? 0)}
                                </p>
                                <p>
                                    <span className="text-muted-foreground">Status: </span>
                                    <StatusBadge status={subscription.status} />
                                </p>
                                <p>
                                    <span className="text-muted-foreground">Periode berakhir: </span>
                                    {formatDate(subscription.current_period_end ?? subscription.trial_ends_at)}
                                </p>
                                {subscription.grandfathered && <p className="text-muted-foreground">Status grandfathered: tanpa tagihan otomatis.</p>}
                            </>
                        )}
                    </CardContent>
                </Card>
            </div>

            <section className="space-y-3">
                <h2 className="text-lg font-semibold">Tagihan</h2>
                {invoices.length === 0 ? (
                    <p className="text-muted-foreground rounded-md border p-6 text-sm">Belum ada tagihan.</p>
                ) : (
                    invoices.map((invoice) => (
                        <Link
                            key={invoice.id}
                            href={route('platform.invoices.show', invoice.id)}
                            className="flex flex-wrap items-center justify-between gap-3 rounded-md border p-4 text-sm"
                        >
                            <span>
                                <span className="block font-medium">{invoice.invoice_number}</span>
                                <span className="text-muted-foreground">{formatDate(invoice.period_start)}</span>
                            </span>
                            <span className="flex items-center gap-3">
                                <span className="font-medium">{formatRupiah(invoice.amount)}</span>
                                <StatusBadge status={invoice.status} />
                            </span>
                        </Link>
                    ))
                )}
            </section>
        </PlatformLayout>
    );
}
