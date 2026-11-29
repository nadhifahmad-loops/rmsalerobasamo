import InputError from '@/components/input-error';
import { formatDate } from '@/components/platform/format-date';
import { StatusBadge } from '@/components/platform/status-badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import PlatformLayout from '@/layouts/platform/layout';
import { formatRupiah } from '@/lib/format';
import type { SubscriptionInvoice } from '@/types/platform';
import { router, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

export default function PlatformInvoiceDetail({ invoice }: { invoice: SubscriptionInvoice }) {
    const { data, setData, post, processing, errors, reset } = useForm({ reason: '' });

    const reject: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('platform.invoices.reject', invoice.id), {
            preserveScroll: true,
            onSuccess: () => reset(),
        });
    };

    const pendingPayment = invoice.payments?.find((payment) => payment.status === 'pending');
    const canVerify = invoice.status === 'pending_verification' && pendingPayment !== undefined;

    return (
        <PlatformLayout title={invoice.invoice_number} description="Detail tagihan dan bukti pembayaran tenant">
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
                                <span className="text-muted-foreground">Catatan penolakan: </span>
                                {invoice.rejection_note}
                            </p>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Bukti pembayaran</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3 text-sm">
                        {invoice.payments?.length === 0 || !invoice.payments ? (
                            <p className="text-muted-foreground">Tenant belum mengirim bukti.</p>
                        ) : (
                            invoice.payments.map((payment) => (
                                <div key={payment.id} className="space-y-1 rounded-md border p-3">
                                    <p className="font-medium">{payment.payment_number}</p>
                                    <p>
                                        <span className="text-muted-foreground">Nominal: </span>
                                        {formatRupiah(payment.amount)}
                                    </p>
                                    <p>
                                        <span className="text-muted-foreground">Dikirim: </span>
                                        {formatDate(payment.submitted_at)}
                                    </p>
                                    <StatusBadge status={payment.status} />
                                    {payment.note && <p className="text-muted-foreground">Catatan tenant: {payment.note}</p>}
                                    {payment.rejection_reason && <p>Alasan penolakan: {payment.rejection_reason}</p>}
                                    <a href={payment.proof_url} target="_blank" rel="noreferrer" className="block underline">
                                        Lihat bukti
                                    </a>
                                </div>
                            ))
                        )}
                    </CardContent>
                </Card>
            </div>

            {canVerify && (
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Verifikasi</CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-4 sm:flex-row sm:items-start">
                        <Button
                            type="button"
                            onClick={() => router.post(route('platform.invoices.approve', invoice.id), { preserveScroll: true })}
                            disabled={processing}
                        >
                            Setujui pembayaran
                        </Button>
                        <form onSubmit={reject} className="flex flex-1 flex-wrap items-end gap-3">
                            <div className="grid flex-1 gap-2">
                                <Label htmlFor="reason">Alasan penolakan</Label>
                                <Input
                                    id="reason"
                                    value={data.reason}
                                    onChange={(e) => setData('reason', e.target.value)}
                                    maxLength={500}
                                    placeholder="Contoh: bukti transfer tidak terbaca"
                                    required
                                />
                                <InputError message={errors.reason} />
                            </div>
                            <Button type="submit" variant="destructive" disabled={processing}>
                                Tolak
                            </Button>
                        </form>
                    </CardContent>
                </Card>
            )}
        </PlatformLayout>
    );
}
