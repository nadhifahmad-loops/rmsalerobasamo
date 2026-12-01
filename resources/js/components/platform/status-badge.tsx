import { Badge } from '@/components/ui/badge';

const STATUS_LABEL: Record<string, string> = {
    trialing: 'Trial',
    active: 'Aktif',
    past_due: 'Menunggu bayar',
    expired: 'Berakhir',
    canceled: 'Dibatalkan',
    suspended: 'Ditangguhkan',
    pending: 'Belum dibayar',
    awaiting_payment: 'Menunggu pembayaran',
    paid: 'Lunas',
    failed: 'Gagal',
    refunded: 'Direfund',
    inactive: 'Nonaktif',
};

export function StatusBadge({ status }: { status: string }) {
    const positive = status === 'paid' || status === 'active';
    const negative = ['failed', 'expired', 'canceled', 'suspended', 'refunded'].includes(status);
    const variant = positive ? 'default' : negative ? 'destructive' : 'secondary';

    return <Badge variant={variant}>{STATUS_LABEL[status] ?? status}</Badge>;
}
