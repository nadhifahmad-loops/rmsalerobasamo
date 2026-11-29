/** Tampilan waktu konsisten untuk area platform (Asia/Jakarta). */
export function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    return new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}
