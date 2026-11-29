import { Pagination } from '@/components/catalog/pagination';
import { FlashMessage } from '@/components/flash-message';
import { formatDate } from '@/components/platform/format-date';
import { StatusBadge } from '@/components/platform/status-badge';
import { ProofUploadForm } from '@/components/subscription/proof-upload-form';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatRupiah } from '@/lib/format';
import type { SharedData } from '@/types';
import type { PlatformInvoicePage, Subscription } from '@/types/platform';
import { Head, usePage } from '@inertiajs/react';

interface Props {
    subscription: Subscription;
    invoices: PlatformInvoicePage;
}

export default function SubscriptionIndex({ subscription, invoices }: Props) {
    const { props } = usePage<SharedData>();
    const canManage = Boolean(props.auth.user?.permissions['manage-subscription']);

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
                        invoices.data.map((invoice) => (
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
                                    {invoice.rejection_note && <p className="mt-3 text-sm">Catatan verifikasi: {invoice.rejection_note}</p>}
                                    {invoice.payments?.map((payment) => (
                                        <div key={payment.id} className="mt-3 text-sm">
                                            <a href={payment.proof_url} target="_blank" rel="noreferrer" className="underline">
                                                Lihat bukti {payment.payment_number}
                                            </a>
                                            {payment.rejection_reason && (
                                                <p className="text-muted-foreground">Alasan penolakan: {payment.rejection_reason}</p>
                                            )}
                                        </div>
                                    ))}
                                    {canManage && ['unpaid', 'rejected'].includes(invoice.status) && <ProofUploadForm invoice={invoice} />}
                                </CardContent>
                            </Card>
                        ))
                    )}
                    <Pagination links={invoices.links} />
                </section>
            </div>
        </AppLayout>
    );
}
