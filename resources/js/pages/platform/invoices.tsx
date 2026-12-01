import { Pagination } from '@/components/catalog/pagination';
import { formatDate } from '@/components/platform/format-date';
import { StatusBadge } from '@/components/platform/status-badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import PlatformLayout from '@/layouts/platform/layout';
import { formatRupiah } from '@/lib/format';
import type { PlatformInvoicePage } from '@/types/platform';
import { Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface Props {
    invoices: PlatformInvoicePage;
    filters: { status: string };
}

const statusOptions = [
    ['', 'Semua status'],
    ['pending', 'Belum dibayar'],
    ['awaiting_payment', 'Menunggu pembayaran'],
    ['paid', 'Lunas'],
    ['failed', 'Gagal'],
    ['expired', 'Kedaluwarsa'],
    ['canceled', 'Dibatalkan'],
    ['refunded', 'Direfund'],
];

export default function PlatformInvoices({ invoices, filters }: Props) {
    const { data, setData, get, processing } = useForm({ status: filters.status });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        get(route('platform.invoices.index'), { preserveState: true, preserveScroll: true });
    };

    return (
        <PlatformLayout title="Tagihan langganan" description="Pantau tagihan dan konfirmasi otomatis dari gateway pembayaran">
            <form onSubmit={submit} className="flex flex-wrap items-end gap-3">
                <div className="grid gap-2">
                    <Label htmlFor="status">Status</Label>
                    <Select value={data.status} onValueChange={(value) => setData('status', value)}>
                        <SelectTrigger id="status" className="w-56">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {statusOptions.map(([value, label]) => (
                                <SelectItem key={value} value={value}>
                                    {label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                <Button type="submit" disabled={processing}>
                    Terapkan
                </Button>
            </form>

            <div className="space-y-3">
                {invoices.data.length === 0 ? (
                    <p className="text-muted-foreground rounded-md border p-6 text-sm">Tidak ada tagihan pada filter ini.</p>
                ) : (
                    invoices.data.map((invoice) => (
                        <Card key={invoice.id}>
                            <CardContent className="flex flex-wrap items-center justify-between gap-3 pt-6">
                                <div>
                                    <Link href={route('platform.invoices.show', invoice.id)} className="font-medium underline">
                                        {invoice.invoice_number}
                                    </Link>
                                    <p className="text-muted-foreground text-sm">
                                        {invoice.tenant_name ?? 'Tenant'} · {formatDate(invoice.created_at)}
                                    </p>
                                </div>
                                <div className="flex items-center gap-3">
                                    <span className="font-medium">{formatRupiah(invoice.amount)}</span>
                                    <StatusBadge status={invoice.status} />
                                </div>
                            </CardContent>
                        </Card>
                    ))
                )}
            </div>
            <Pagination links={invoices.links} />
        </PlatformLayout>
    );
}
