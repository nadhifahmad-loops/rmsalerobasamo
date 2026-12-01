import { Pagination } from '@/components/catalog/pagination';
import { FlashMessage } from '@/components/flash-message';
import { formatDate } from '@/components/platform/format-date';
import { StatusBadge } from '@/components/platform/status-badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatRupiah } from '@/lib/format';
import type { SharedData } from '@/types';
import type { PlatformInvoicePage, Subscription } from '@/types/platform';
import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    subscription: Subscription;
    invoices: PlatformInvoicePage;
}

const GATEWAY_LABEL: Record<string, string> = {
    xendit: 'Xendit',
    midtrans: 'Midtrans',
};

export default function SubscriptionIndex({ subscription, invoices }: Props) {
    const { props } = usePage<SharedData>();
    const canManage = Boolean(props.auth.user?.permissions['manage-subscription']);
    const [processingInvoice, setProcessingInvoice] = useState<number | null>(null);

    const pay = (invoiceId: number) => {
        setProcessingInvoice(invoiceId);
        router.post(route('subscription.invoices.pay', invoiceId), {}, { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Langganan', href: route('subscription.index') }]}>
            <Head title="Langganan" />
            <div className="space-y-6 px-4 py-6">
                <FlashMessage />

                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">Langganan usaha</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-4 text-sm sm:grid-cols-2">
                        <div>
                            <p className="text-muted-foreground">Paket</p>
                            <p className="font-medium">{subscription.plan?.name ?? '—'}</p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">Status</p>
                            <StatusBadge status={subscription.status} />
                        </div>
                        <div>
                            <p className="text-muted-foreground">Berlaku sampai</p>
                            <p>{formatDate(subscription.current_period_end ?? subscription.trial_ends_at)}</p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">Harga per periode</p>
                            <p>{formatRupiah(subscription.plan?.price ?? 0)}</p>
                        </div>
                        {subscription.grace_until && subscription.status === 'past_due' && (
                            <p className="text-muted-foreground sm:col-span-2">
                                Batas pembayaran: {formatDate(subscription.grace_until)}. Setelah itu akses POS ditangguhkan; data tetap tersimpan.
                            </p>
                        )}
                        {subscription.grandfathered && (
                            <p className="text-muted-foreground sm:col-span-2">
                                Akun ini menggunakan status khusus: tidak ada trial berjalan dan tidak ada tagihan otomatis.
                            </p>
                        )}
                    </CardContent>
                </Card>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">Tagihan</h2>
                    {invoices.data.length === 0 ? (
                        <p className="text-muted-foreground rounded-md border p-6 text-sm">Belum ada tagihan.</p>
                    ) : (
                        invoices.data.map((invoice) => {
                            const pending = invoice.payments?.find((payment) => payment.status === 'pending');
                            const canPay = canManage && ['pending', 'failed', 'expired'].includes(invoice.status);

                            return (
                                <Card key={invoice.id}>
                                    <CardContent className="pt-6">
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <p className="font-medium">{invoice.invoice_number}</p>
                                                <p className="text-muted-foreground text-sm">
                                                    {invoice.plan_name} · {formatDate(invoice.period_start)} – {formatDate(invoice.period_end)}
                                                </p>
                                            </div>
                                            <div className="text-right">
                                                <p className="font-medium">{formatRupiah(invoice.amount)}</p>
                                                <StatusBadge status={invoice.status} />
                                            </div>
                                        </div>

                                        {invoice.rejection_note && <p className="mt-3 text-sm">Catatan pembayaran: {invoice.rejection_note}</p>}

                                        {invoice.payments?.map((payment) => (
                                            <div key={payment.id} className="mt-3 space-y-1 border-t pt-3 text-sm">
                                                <p className="font-medium">
                                                    {payment.payment_number} · {GATEWAY_LABEL[payment.gateway ?? ''] ?? payment.payment_method}
                                                </p>
                                                <p className="text-muted-foreground">
                                                    Status gateway: {payment.gateway_status ?? '—'} · {formatRupiah(payment.amount)}
                                                </p>
                                                {payment.paid_at && <p className="text-muted-foreground">Dibayar: {formatDate(payment.paid_at)}</p>}
                                                {payment.rejection_reason && <p>Alasan: {payment.rejection_reason}</p>}
                                            </div>
                                        ))}

                                        {invoice.status === 'awaiting_payment' && pending?.gateway_redirect_url && (
                                            <a
                                                href={pending.gateway_redirect_url}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="mt-4 inline-block text-sm underline"
                                            >
                                                Lanjutkan pembayaran
                                            </a>
                                        )}

                                        {canPay && (
                                            <Button
                                                type="button"
                                                className="mt-4"
                                                onClick={() => pay(invoice.id)}
                                                disabled={processingInvoice === invoice.id || pending !== undefined}
                                            >
                                                {processingInvoice === invoice.id ? 'Membuka pembayaran…' : 'Bayar sekarang'}
                                            </Button>
                                        )}
                                    </CardContent>
                                </Card>
                            );
                        })
                    )}
                    <Pagination links={invoices.links} />
                </section>
            </div>
        </AppLayout>
    );
}
