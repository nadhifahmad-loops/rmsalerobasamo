import { formatDate } from '@/components/platform/format-date';
import { StatusBadge } from '@/components/platform/status-badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import PlatformLayout from '@/layouts/platform/layout';
import { formatRupiah } from '@/lib/format';
import type { SubscriptionInvoice } from '@/types/platform';

export default function PlatformInvoiceDetail({ invoice }: { invoice: SubscriptionInvoice }) {
    return (
        <PlatformLayout title={invoice.invoice_number} description="Detail tagihan dan pembayaran tenant">
            <div className="grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Tagihan</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-2 text-sm">
                        <p>
                            <span className="text-muted-foreground">Tenant: </span>
                            {invoice.tenant?.name ?? invoice.tenant_name ?? '—'}
                        </p>
                        <p>
                            <span className="text-muted-foreground">Paket: </span>
                            {invoice.plan_name}
                        </p>
                        <p>
                            <span className="text-muted-foreground">Nominal: </span>
                            {formatRupiah(invoice.amount)}
                        </p>
                        <p>
                            <span className="text-muted-foreground">Periode: </span>
                            {formatDate(invoice.period_start)} – {formatDate(invoice.period_end)}
                        </p>
                        <p>
                            <span className="text-muted-foreground">Jatuh tempo: </span>
                            {formatDate(invoice.due_at)}
                        </p>
                        <p className="flex items-center gap-2">
                            <span className="text-muted-foreground">Status: </span>
                            <StatusBadge status={invoice.status} />
                        </p>
                        {invoice.rejection_note && (
                            <p>
                                <span className="text-muted-foreground">Catatan pembayaran: </span>
                                {invoice.rejection_note}
                            </p>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Pembayaran</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3 text-sm">
                        <p className="text-muted-foreground">Pembayaran dikonfirmasi otomatis oleh Midtrans.</p>
                        {invoice.payments?.length === 0 || !invoice.payments ? (
                            <p className="text-muted-foreground">Tenant belum memulai pembayaran.</p>
                        ) : (
                            invoice.payments.map((payment) => (
                                <div key={payment.id} className="space-y-1 rounded-md border p-3">
                                    <p className="font-medium">{payment.payment_number}</p>
                                    <p>
                                        <span className="text-muted-foreground">Gateway: </span>
                                        {payment.gateway === 'midtrans' ? 'Midtrans' : payment.payment_method}
                                    </p>
                                    <p>
                                        <span className="text-muted-foreground">Nominal: </span>
                                        {formatRupiah(payment.amount)}
                                    </p>
                                    <p>
                                        <span className="text-muted-foreground">Dibuat: </span>
                                        {formatDate(payment.submitted_at)}
                                    </p>
                                    <p>
                                        <span className="text-muted-foreground">Status gateway: </span>
                                        {payment.gateway_status ?? '—'}
                                    </p>
                                    <StatusBadge status={payment.status} />
                                    {payment.paid_at && <p>Dikonfirmasi: {formatDate(payment.paid_at)}</p>}
                                    {payment.rejection_reason && <p>Alasan: {payment.rejection_reason}</p>}
                                    {payment.proof_url && (
                                        <a href={payment.proof_url} target="_blank" rel="noreferrer" className="block underline">
                                            Lihat bukti lama
                                        </a>
                                    )}
                                </div>
                            ))
                        )}
                    </CardContent>
                </Card>
            </div>
        </PlatformLayout>
    );
}
