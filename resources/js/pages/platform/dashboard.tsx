import { formatDate } from '@/components/platform/format-date';
import { StatusBadge } from '@/components/platform/status-badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import PlatformLayout from '@/layouts/platform/layout';
import { formatRupiah } from '@/lib/format';
import type { PlatformMetrics } from '@/types/platform';
import { Link } from '@inertiajs/react';

interface Props {
    metrics: PlatformMetrics;
    status_counts: { active: number; suspended: number; inactive: number };
    subscription_counts: Record<string, number>;
    pending_invoices: Array<{
        id: number;
        invoice_number: string;
        amount: number;
        status: string;
        created_at: string;
        tenant_name: string;
    }>;
    revenue_by_period: Array<{ period: string; total: number }>;
    payment_methods: Record<string, number>;
    failed_payments_list: Array<{
        id: number;
        payment_number: string;
        amount: number;
        status: string;
        gateway_status: string | null;
        created_at: string;
    }>;
    webhook_events: Record<string, number>;
    gateway: { name: string; available: string[]; configured: boolean };
}

export default function PlatformDashboard({
    metrics,
    status_counts,
    subscription_counts,
    pending_invoices,
    revenue_by_period,
    payment_methods,
    failed_payments_list,
    webhook_events,
    gateway,
}: Props) {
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
                        <CardTitle className="text-sm font-medium">Menunggu bayar</CardTitle>
                    </CardHeader>
                    <CardContent className="text-xl font-semibold">{metrics.awaiting_payment}</CardContent>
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
                        <CardTitle className="text-base">Tagihan menunggu pembayaran</CardTitle>
                        <Link href={route('platform.invoices.index', { status: 'awaiting_payment' })} className="text-sm underline">
                            Lihat semua
                        </Link>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {pending_invoices.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Tidak ada tagihan yang menunggu pembayaran.</p>
                        ) : (
                            pending_invoices.map((invoice) => (
                                <Link
                                    key={invoice.id}
                                    href={route('platform.invoices.show', invoice.id)}
                                    className="flex items-center justify-between gap-3 rounded-md border p-3 text-sm"
                                >
                                    <span>
                                        <span className="block font-medium">{invoice.tenant_name ?? invoice.invoice_number}</span>
                                        <span className="text-muted-foreground">{formatDate(invoice.created_at)}</span>
                                    </span>
                                    <span className="font-medium">{formatRupiah(invoice.amount)}</span>
                                </Link>
                            ))
                        )}
                    </CardContent>
                </Card>
            </section>

            <section className="grid gap-4 lg:grid-cols-3">
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Pendapatan per bulan</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-2 text-sm">
                        {revenue_by_period.length === 0 ? (
                            <p className="text-muted-foreground">Belum ada pembayaran lunas.</p>
                        ) : (
                            revenue_by_period.map((row) => (
                                <div key={row.period} className="flex items-center justify-between">
                                    <span>{row.period}</span>
                                    <span className="font-medium">{formatRupiah(row.total)}</span>
                                </div>
                            ))
                        )}
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Metode bayar</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-2 text-sm">
                        {Object.keys(payment_methods).length === 0 ? (
                            <p className="text-muted-foreground">Belum ada data.</p>
                        ) : (
                            Object.entries(payment_methods).map(([method, total]) => (
                                <div key={method} className="flex items-center justify-between">
                                    <span>{method}</span>
                                    <span className="font-medium">{total}</span>
                                </div>
                            ))
                        )}
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Gateway pembayaran</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-2 text-sm">
                        <div className="flex items-center justify-between">
                            <span>Provider aktif</span>
                            <span className="font-medium capitalize">{gateway.name}</span>
                        </div>
                        <div className="flex items-center justify-between">
                            <span>Konfigurasi</span>
                            <StatusBadge status={gateway.configured ? 'active' : 'failed'} />
                        </div>
                        <p className="text-muted-foreground">Tersedia: {gateway.available.join(', ')}</p>
                        <Link href={route('platform.billing-settings.index')} className="inline-block underline">
                            Pengaturan tagihan
                        </Link>
                    </CardContent>
                </Card>
            </section>

            <section className="grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Pembayaran gagal</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3 text-sm">
                        <p className="text-muted-foreground">Total: {metrics.failed_payments}</p>
                        {failed_payments_list.length === 0 ? (
                            <p className="text-muted-foreground">Tidak ada pembayaran gagal.</p>
                        ) : (
                            failed_payments_list.map((payment) => (
                                <Link
                                    key={payment.id}
                                    href={route('platform.invoices.index')}
                                    className="flex items-center justify-between gap-3 rounded-md border p-3"
                                >
                                    <span>
                                        <span className="block font-medium">{payment.payment_number}</span>
                                        <span className="text-muted-foreground">{payment.gateway_status ?? '—'}</span>
                                    </span>
                                    <span className="font-medium">{formatRupiah(payment.amount)}</span>
                                </Link>
                            ))
                        )}
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Event webhook</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-2 text-sm">
                        {Object.keys(webhook_events).length === 0 ? (
                            <p className="text-muted-foreground">Belum ada event webhook diterima.</p>
                        ) : (
                            Object.entries(webhook_events).map(([status, total]) => (
                                <div key={status} className="flex items-center justify-between">
                                    <StatusBadge status={status} />
                                    <span className="font-medium">{total}</span>
                                </div>
                            ))
                        )}
                        <p className="text-muted-foreground">Transaksi gateway tercatat: {metrics.gateway_transactions}</p>
                    </CardContent>
                </Card>
            </section>
        </PlatformLayout>
    );
}
