# Deployment

Prosedur ini dipakai untuk staging dan produksi. **Staging lebih dulu.** Jalankan backup sebelum migrasi, dan gunakan `php artisan migrate`, bukan `migrate:fresh`.

## 1. Prasyarat

- PHP 8.2+ dengan ekstensi `pdo_mysql`, `mysqli`, `mbstring`, `xml`, `curl`, `zip`, `gd` atau `imagick` untuk upload gambar produk.
- Composer 2, Node.js 20+, npm.
- MySQL 8 dengan akun least-privilege: `SELECT`, `INSERT`, `UPDATE`, `DELETE`, `CREATE`, `ALTER`, `DROP`, `INDEX`, `REFERENCES` pada database aplikasi.
- Akses SSH ke server staging/produksi dan path root aplikasi.
- Konfigurasi scheduler (cron) dan `storage:link`.

> `GD` tidak tersedia di environment pengembangan. Upload gambar produk tetap memerlukan `gd`/`imagick` di produksi; alur pembayaran langganan Xendit tidak menerima upload bukti.

## 2. Konfigurasi `.env`

Contoh nilai staging (ganti placeholder; **jangan** commit `.env`):

```dotenv
APP_NAME="POS Salero Basamo Jati"
APP_ENV=staging
APP_KEY=base64:...
APP_DEBUG=false
APP_URL=https://staging.example.test
APP_TIMEZONE=Asia/Jakarta

LOG_CHANNEL=stack
LOG_LEVEL=info

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=pos_staging
DB_USERNAME=pos_staging_user
DB_PASSWORD=...

SESSION_DRIVER=database
SESSION_ENCRYPT=false
CACHE_STORE=database
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=public
MAIL_MAILER=log

POS_SEED_USERS=false

# Gateway tagihan langganan (Standard Automated Payment)
BILLING_GATEWAY=xendit
BILLING_GRACE_DAYS=5
BILLING_EMAIL_ENABLED=true

# Xendit: mulai dari sandbox. Secret/callback token hanya disimpan di environment.
XENDIT_SECRET_KEY=
XENDIT_CALLBACK_TOKEN=
XENDIT_BUSINESS_ID=
XENDIT_BASE_URL=https://api.xendit.co
XENDIT_SUCCESS_RETURN_URL=https://staging.example.test/subscription?payment=success
XENDIT_CANCEL_RETURN_URL=https://staging.example.test/subscription?payment=cancel

# Adapter alternatif, tidak aktif secara default.
MIDTRANS_SERVER_KEY=
MIDTRANS_MERCHANT_ID=
MIDTRANS_IS_PRODUCTION=false
```

`FILESYSTEM_DISK=public` tidak wajib untuk billing karena kode tidak menyimpan bukti pembayaran baru, namun direktori `storage/app/public` tetap harus dapat ditulis untuk upload gambar produk dan histori lama.

Jangan mengisi `XENDIT_SECRET_KEY`, `XENDIT_CALLBACK_TOKEN`, atau kunci Midtrans di repository. Setelah `config:cache`, perubahan nilai `.env` tidak berlaku sampai `php artisan config:clear` dijalankan.

Sebelum deploy pertama, jalankan `php artisan key:generate`. Untuk produksi, nyatakan HTTPS dan sesi aman di web server.

## 3. Deploy

Dari root aplikasi di server staging:

```bash
git fetch --all
git checkout main
git pull --ff-only origin main

composer install --no-dev --prefer-dist --optimize-autoloader
npm ci
npm run build

php artisan migrate --force --no-interaction
php artisan storage:link

php artisan config:clear
php artisan view:clear
php artisan config:cache
php artisan view:cache
```

Catatan penting:

- **Jangan** jalankan `php artisan optimize` atau `php artisan route:cache`. Beberapa route memakai Closure, sehingga `route:cache` akan gagal.
- `config:cache` hanya boleh dijalankan setelah semua nilai `.env` final. Bila mengubah `.env`, jalankan `php artisan config:clear` terlebih dahulu.
- `migrate` aman untuk data existing. **Jangan pernah** memakai `migrate:fresh` pada staging/produksi yang sudah berisi transaksi.
- Migration `2026_11_27_000004_scope_unique_constraints_to_tenant.php` melepas dan memasang kembali FK serta mengganti index. Pastikan backup tersedia sebelum menjalankannya pada database yang belum termigrasi.

## 4. Scheduler invoice

Scheduler membuat invoice saat trial habis, pukul 01:00 `Asia/Jakarta`, dengan `withoutOverlapping()`. Tambahkan satu cron entry:

```cron
* * * * * cd /path/ke/aplikasi && php artisan schedule:run >> /dev/null 2>&1
```

Verifikasi:

```bash
php artisan schedule:list
php artisan subscriptions:generate-invoices --no-interaction
```

Perintah invoice bersifat idempoten: menjalankannya dua kali tidak membuat invoice duplikat untuk periode yang sama.

Rekonsiliasi gateway juga dipasang tiap jam dengan `withoutOverlapping()`, dan proses siklus langganan berjalan harian pukul `02:00 Asia/Jakarta`. Verifikasi:

```bash
php artisan schedule:list
php artisan subscriptions:reconcile-gateway --gateway=xendit --no-interaction
php artisan subscriptions:process-lifecycle --no-interaction
```

Rekonsiliasi menarik status sesi yang masih tertunda lewat `GET /sessions/{session_id}`. Proses lifecycle mengirim pengingat, menjalankan masa tenggang dari `/platform/billing-settings` (default 5 hari), lalu menyuspend tenant bila tetap belum lunas. Data tidak dihapus dan akses pulih saat pembayaran dikonfirmasi.

## 5. Bootstrap Super Admin

Akun platform **tidak boleh** memiliki `tenant_id` dan tidak dibuat oleh `user:create` (perintah itu selalu memilih tenant). Setelah migrasi, buat akun dan daftarkan ke `platform_admins`:

```bash
php artisan tinker
```

```php
use App\Models\PlatformAdmin;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

$user = User::create([
    'tenant_id' => null,
    'name' => 'Super Admin',
    'username' => 'superadmin',
    'email' => 'superadmin@example.test',
    'password' => Hash::make('ganti-password-kuat'),
    'role_id' => Role::where('name', 'owner')->value('id'),
    'is_active' => true,
]);

PlatformAdmin::create([
    'user_id' => $user->id,
    'role' => PlatformAdmin::ROLE_SUPER_ADMIN,
]);
```

Ganti username/email/password sebelum dipakai. Jangan menyimpan kredensial ini di repository atau log.

Setelah login ke `/platform`, buat minimal satu paket aktif di `/platform/plans`. Registrasi publik memerlukan paket aktif; tanpa paket, `/register` tidak dapat menyelesaikan trial.

## 6. Webhook Xendit

Endpoint callback adalah `POST /billing/xendit/notify`. Endpoint ini tidak memakai session dan dikecualikan dari CSRF; keamanannya bergantung pada header `x-callback-token` yang diverifikasi dengan `hash_equals()`, pencocokan `business_id`, referensi, nominal, dan mata uang terhadap invoice.

- Di dashboard Xendit, daftarkan **Callback URL** `https://domain-aplikasi/billing/xendit/notify` dan gunakan callback token yang sama dengan `XENDIT_CALLBACK_TOKEN`.
- Isi `XENDIT_BUSINESS_ID` bila akun/merchant menyediakannya agar webhook dari business lain ditolak.
- Gunakan kredensial sandbox untuk staging. Jangan arahkan return URL ke halaman yang meminta login; return URL hanya untuk pengalaman pengguna, bukan bukti pembayaran.
- Pastikan webhook dapat dijangkau publik via HTTPS. Jika belum, jalur rekonsiliasi di §4 tetap mengonfirmasi pembayaran.
- Respons `200` berisi `{"status":"ok"}` untuk event baru, `{"status":"duplicate"}` untuk replay, `403` untuk token/business tidak valid, dan `422` untuk nominal/currency/referensi tidak cocok. Setiap event tercatat di `payment_webhook_events`.

## 7. Smoke staging

Jalankan pemeriksaan berikut setelah deploy:

```bash
php artisan migrate:status --no-ansi
php artisan route:list --no-ansi
php artisan about --only=environment,drivers
php artisan test --colors=never --compact
```

Alur manual di browser staging:

1. Buka `/register`, daftarkan tenant uji, pastikan owner langsung masuk ke `/dashboard` dan trial 1 bulan tercatat di `/subscription`.
2. Pastikan tenant baru tidak melihat data tenant legacy.
3. Pada tenant legacy, buka order/membayar seperti biasa; struk tetap dapat dicetak ulang.
4. Setelah trial habis (atau dengan data uji yang sesuai), jalankan scheduler, lalu tekan "Bayar Sekarang" di `/subscription` dan selesaikan pembayaran sandbox Xendit.
5. Setelah redirect, jalankan `php artisan subscriptions:reconcile-gateway --gateway=xendit` bila webhook belum aktif. Pastikan invoice lunas, subscription aktif memakai rentang invoice tanpa periode gratis baru, tenant `suspended` pulih, dan audit tercatat dengan `tenant_id = null` serta `user_id = null`.
6. Uji webhook sandbox dengan token salah dan nominal salah: berturut-turut harus `403` dan `422`, tanpa mengubah status invoice. Uji replay event sukses: harus `{"status":"duplicate"}` dan tidak menambah audit.
7. Coba akses `/platform` dengan akun tenant: harus 403.
8. Coba akun tenant `suspended`: tetap boleh membuka `/subscription` untuk membayar, tetapi 403 pada area POS.
9. Uji `/platform/billing-settings` hanya untuk Super Admin: ubah masa tenggang dan pastikan nilai 0 ditolak.
10. Uji tampilan halaman pada desktop dan mobile.

## 8. Rollback

Rollback hanya bila diperlukan dan dengan backup terbaru:

```bash
php artisan migrate:rollback --step=1 --force --no-interaction
```

Untuk rollback terarah pada migration tertentu, gunakan `--path=` dan, bila perlu, `--batch=` sesuai `migrate:status`. Hindari rollback massal yang menurunkan `tenant_id` menjadi nullable atau menghapus tabel berisi histori transaksi tanpa prosedur backup/restore.

## 9. Deploy produksi

Lakukan setelah staging smoke lolos:

1. Backup database dan file `storage/app/public`.
2. Ulangi langkah deploy di server produksi dengan `.env` produksi.
3. `php artisan migrate --force --no-interaction` — bukan `migrate:fresh`.
4. Jalankan smoke yang sama, ditambah pemeriksaan log aplikasi dan scheduler beberapa hari berturut-turut.
5. Pantau invoice pertama yang dibuat otomatis setelah trial tenant baru berakhir.

## 10. Referensi

- `docs/DATABASE-DESIGN.md` untuk constraint, index, dan relasi.
- `docs/TESTING-CHECKLIST.md` §20–§21 untuk catatan historis Phase 2 dan smoke MySQL, serta §25 untuk verifikasi billing Xendit.
- `docs/BACKUP-RESTORE.md` untuk prosedur backup/restore.
- `docs/BUSINESS-RULES.md` §11–§12 untuk aturan trial, invoice, konfirmasi gateway, dan masa tenggang.
