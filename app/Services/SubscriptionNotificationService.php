<?php

namespace App\Services;

use App\Models\PlatformAdmin;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SubscriptionBillingNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Satu-satunya tempat yang menentukan penerima dan isi email tagihan.
 * Email bersifat pendukung; kegagalan pengiriman tidak membatalkan transaksi
 * yang sudah dikonfirmasi gateway.
 */
final class SubscriptionNotificationService
{
    public function invoiceCreated(SubscriptionInvoice $invoice): void
    {
        $this->send(
            $invoice,
            'Invoice langganan '.$invoice->invoice_number.' terbit',
            [
                'Invoice '.$invoice->invoice_number.' telah terbit untuk periode '.
                    $invoice->period_start->translatedFormat('d M Y').' sampai '.
                    $invoice->period_end->translatedFormat('d M Y').'.',
                'Nominal: '.$this->rupiah($invoice->amount).'. Jatuh tempo: '.
                    $invoice->due_at->translatedFormat('d M Y').'.',
            ],
        );
    }

    public function invoiceReminder(SubscriptionInvoice $invoice): void
    {
        $this->send(
            $invoice,
            'Pengingat tagihan '.$invoice->invoice_number,
            [
                'Tagihan '.$invoice->invoice_number.' belum lunas dan jatuh tempo pada '.
                    $invoice->due_at->translatedFormat('d M Y').'.',
                'Nominal: '.$this->rupiah($invoice->amount).'. Silakan selesaikan pembayaran.',
            ],
        );
    }

    public function paymentSucceeded(SubscriptionInvoice $invoice, SubscriptionPayment $payment): void
    {
        $this->send(
            $invoice,
            'Pembayaran langganan '.$invoice->invoice_number.' berhasil',
            [
                'Pembayaran '.$payment->payment_number.' untuk invoice '.$invoice->invoice_number.' telah diterima.',
                'Nominal: '.$this->rupiah($payment->amount).'. Langganan aktif sampai '.
                    optional($invoice->period_end)->translatedFormat('d M Y').'.',
            ],
        );
    }

    public function paymentFailed(SubscriptionInvoice $invoice, SubscriptionPayment $payment): void
    {
        $this->send(
            $invoice,
            'Pembayaran langganan '.$invoice->invoice_number.' gagal',
            [
                'Pembayaran '.$payment->payment_number.' tidak berhasil dikonfirmasi ('.
                    ($payment->gateway_status ?? 'status tidak tersedia').').',
                'Tagihan tetap tersimpan. Silakan buka halaman langganan untuk mencoba lagi.',
            ],
        );
    }

    public function subscriptionExpired(SubscriptionInvoice $invoice): void
    {
        $this->send(
            $invoice,
            'Langganan berakhir',
            [
                'Masa tenggang untuk invoice '.$invoice->invoice_number.' telah habis.',
                'Akses POS ditangguhkan. Data usaha tetap tersimpan dan dapat dipulihkan setelah pembayaran.',
            ],
        );
    }

    /**
     * @param  list<string>  $lines
     */
    private function send(SubscriptionInvoice $invoice, string $subject, array $lines): void
    {
        if (! (bool) config('billing.notifications.enabled', true)) {
            return;
        }

        $recipients = $this->recipients((int) $invoice->tenant_id);

        if ($recipients === []) {
            return;
        }

        $tenantUrl = route('subscription.index');
        $platformUrl = route('platform.invoices.show', $invoice->id);
        $lines[] = 'Halaman tenant: '.$tenantUrl;
        $lines[] = 'Halaman platform: '.$platformUrl;

        try {
            Notification::route('mail', $recipients)->notify(
                new SubscriptionBillingNotification($subject, $lines),
            );
        } catch (Throwable $exception) {
            Log::error('Gagal mengirim notifikasi email tagihan.', [
                'invoice_id' => $invoice->id,
                'tenant_id' => $invoice->tenant_id,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    private function rupiah(int $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }

    /**
     * @return list<string>
     */
    private function recipients(int $tenantId): array
    {
        // Notifikasi dipanggil oleh scheduler/platform tanpa konteks tenant.
        $emails = User::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->whereHas('role', fn ($query) => $query->whereIn('name', ['owner', 'admin']))
            ->whereNotNull('email')
            ->pluck('email')
            ->all();

        $platformEmails = PlatformAdmin::query()
            ->where('role', PlatformAdmin::ROLE_SUPER_ADMIN)
            ->whereHas('user', fn ($query) => $query->whereNotNull('email'))
            ->with('user')
            ->get()
            ->pluck('user.email')
            ->all();

        $unique = [];

        foreach (array_merge($emails, $platformEmails) as $email) {
            if (! is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }

            $key = strtolower($email);

            if (! isset($unique[$key])) {
                $unique[$key] = $email;
            }
        }

        $tenant = Tenant::query()->find($tenantId);

        if ($tenant !== null && filter_var($tenant->email, FILTER_VALIDATE_EMAIL) !== false) {
            $key = strtolower((string) $tenant->email);

            if (! isset($unique[$key])) {
                $unique[$key] = (string) $tenant->email;
            }
        }

        return array_values($unique);
    }
}
