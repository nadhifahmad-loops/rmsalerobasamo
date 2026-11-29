import { formatDate } from '@/components/platform/format-date';
import { StatusBadge } from '@/components/platform/status-badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import PlatformLayout from '@/layouts/platform/layout';
import { formatRupiah } from '@/lib/format';
import type { PlatformMetrics, SubscriptionInvoice } from '@/types/platform';
import { Link } from '@inertiajs/react';

interface Props {
    metrics: PlatformMetrics;
    status_counts: { active: number; suspended: number; inactive: number };
    subscription_counts: Record<string, number>;
    pending_invoices: SubscriptionInvoice[];
}

export default function PlatformDashboard({ metrics, status_counts, subscription_counts, pending_invoices }: Props) {
    return (
        <PlatformLayout title="Ringkasan platform" description="Kondisi langganan dan pembayaran yang perlu ditindaklanjuti">
            <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardHeader className="pb-2">
                        <CardTitle className="text-sm font-medium">MRR</CardTitle>
                    </CardHeader>
                    <CardContent className="text-xl font-semibold">{formatRupiah(metrics.mrr)}</CardContent>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardTitle className="text-sm font-medium">Pendapatan</CardTitle>
                    </CardHeader>
                    <CardContent className="text-xl font-semibold">{formatRupiah(metrics.revenue)}</CardContent>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardTitle className="text-sm font-medium">Tenant</CardTitle>
                    </CardHeader>
                    <CardContent className="text-xl font-semibold">
                        {metrics.tenants}
                        <span className="text-muted-foreground ml-2 text-xs">
                            {status_counts.active} aktif · {status_counts.suspended} ditangguhkan
                        </span>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardTitle className="text-sm font-medium">Perlu diverifikasi</CardTitle>
                    </CardHeader>
                    <CardContent className="text-xl font-semibold">{metrics.pending_verification}</CardContent>
                </Card>
            </section>

            <section className="grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Status langganan</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-2 text-sm">
                        {Object.entries(subscription_counts).map(([status, total]) => (
                            <div key={status} className="flex items-center justify-between">
                                <StatusBadge status={status} />
                                <span className="font-medium">{total}</span>
                            </div>
                        ))}
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <CardTitle className="text-base">Menunggu verifikasi</CardTitle>
                        <Link href={route('platform.invoices.index', { status: 'pending_verification' })} className="text-sm underline">
                            Lihat semua
                        </Link>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {pending_invoices.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Tidak ada pembayaran yang menunggu verifikasi.</p>
                        ) : (
                            pending_invoices.map((invoice) => (
                                <Link
                                    key={invoice.id}
                                    href={route('platform.invoices.show', invoice.id)}
                                    className="flex items-center justify-between gap-3 rounded-md border p-3 text-sm"
                                >
                                    <span>
                                        <span className="block font-medium">{invoice.tenant_name ?? 'Tenant'}</span>
                                        <span className="text-muted-foreground">{formatDate(invoice.created_at)}</span>
                                    </span>
                                    <span className="font-medium">{formatRupiah(invoice.amount)}</span>
                                </Link>
                            ))
                        )}
                    </CardContent>
                </Card>
            </section>
        </PlatformLayout>
    );
}
