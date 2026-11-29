import { Badge } from '@/components/ui/badge';

const STATUS_LABEL: Record<string, string> = {
    trial: 'Trial',
    active: 'Aktif',
    past_due: 'Menunggu bayar',
    cancelled: 'Dibatalkan',
    unpaid: 'Belum dibayar',
    pending_verification: 'Menunggu pembayaran',
    paid: 'Lunas',
    rejected: 'Ditolak',
    pending: 'Menunggu konfirmasi',
    suspended: 'Ditangguhkan',
    inactive: 'Nonaktif',
};

export function StatusBadge({ status }: { status: string }) {
    const variant =
        status === 'paid' || status === 'active' ? 'default' : status === 'rejected' || status === 'cancelled' ? 'destructive' : 'secondary';

    return <Badge variant={variant}>{STATUS_LABEL[status] ?? status}</Badge>;
}
