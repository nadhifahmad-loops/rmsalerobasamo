import { FlashMessage } from '@/components/flash-message';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import PlatformLayout from '@/layouts/platform/layout';
import type { BillingSettingsData } from '@/types/platform';
import { router, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

export default function PlatformBillingSettings({ settings, gateway }: BillingSettingsData) {
    const form = useForm({ grace_days: settings.grace_days });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(route('platform.billing-settings.update'), { preserveScroll: true });
    };

    return (
        <PlatformLayout title="Pengaturan tagihan" description="Masa tenggang dan status konfigurasi gateway pembayaran">
            <FlashMessage />
            <Card>
                <CardHeader>
                    <CardTitle className="text-base">Masa tenggang pembayaran</CardTitle>
                </CardHeader>
                <CardContent>
                    <form onSubmit={submit} className="max-w-sm space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="grace_days">Hari setelah jatuh tempo sebelum akses ditangguhkan</Label>
                            <Input
                                id="grace_days"
                                type="number"
                                min={1}
                                max={30}
                                value={form.data.grace_days}
                                onChange={(event) => form.setData('grace_days', Number(event.target.value))}
                            />
                            {form.errors.grace_days && <p className="text-destructive text-sm">{form.errors.grace_days}</p>}
                        </div>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing ? 'Menyimpan…' : 'Simpan'}
                        </Button>
                    </form>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="text-base">Gateway pembayaran</CardTitle>
                </CardHeader>
                <CardContent className="space-y-2 text-sm">
                    <p>
                        Provider aktif: <span className="font-medium capitalize">{gateway.name}</span>
                    </p>
                    <p>Kredensial: {gateway.credentials_configured ? 'terkonfigurasi' : 'belum terkonfigurasi'}</p>
                    <p>Webhook: {gateway.webhook_configured ? 'terkonfigurasi' : 'belum terkonfigurasi'}</p>
                    <p className="text-muted-foreground break-all">URL webhook: {gateway.webhook_url}</p>
                    <p className="text-muted-foreground">
                        Kredensial dan callback token hanya disimpan di environment variable server, tidak di halaman ini.
                    </p>
                    <Button type="button" variant="outline" onClick={() => router.reload()}>
                        Muat ulang status
                    </Button>
                </CardContent>
            </Card>
        </PlatformLayout>
    );
}
