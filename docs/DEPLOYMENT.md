# Deployment

Prosedur ini dipakai untuk staging dan produksi. **Staging lebih dulu.** Jalankan backup sebelum migrasi, dan gunakan `php artisan migrate`, bukan `migrate:fresh`.

## 1. Prasyarat

- PHP 8.2+ dengan ekstensi `pdo_mysql`, `mysqli`, `mbstring`, `xml`, `curl`, `zip`, `gd` atau `imagick` untuk upload gambar produk.
- Composer 2, Node.js 20+, npm.
- MySQL 8 dengan akun least-privilege: `SELECT`, `INSERT`, `UPDATE`, `DELETE`, `CREATE`, `ALTER`, `DROP`, `INDEX`, `REFERENCES` pada database aplikasi.
- Akses SSH ke server staging/produksi dan path root aplikasi.
- Konfigurasi scheduler (cron) dan `storage:link`.

> `GD` tidak tersedia di environment pengembangan. Upload gambar produk dan histori bukti manual lama tetap memerlukan `gd`/`imagick` di produksi; alur pembayaran Midtrans yang baru tidak menerima upload.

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

# Midtrans: mulai dari sandbox. Server key hanya disimpan di environment.
MIDTRANS_SERVER_KEY=
MIDTRANS_IS_PRODUCTION=false
```

`FILESYSTEM_DISK=public` tidak wajib untuk billing karena kode memakai `Storage::disk('public')` secara eksplisit, namun direktori `storage/app/public` tetap harus dapat ditulis untuk upload gambar produk dan histori bukti lama.

Jangan mengisi `MIDTRANS_SERVER_KEY` di repository. Setelah `config:cache`, perubahan nilai `.env` tidak berlaku sampai `php artisan config:clear` dijalankan.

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

Rekonsiliasi Midtrans juga dipasang harian-tiap-jam dengan `withoutOverlapping()`. Verifikasi:

```bash
php artisan schedule:list
php artisan subscriptions:reconcile-midtrans --no-interaction
```

Job ini menarik status transaksi yang masih `pending` melalui Status API. Dengan ini staging lokal tanpa URL publik tetap dapat mengonfirmasi pembayaran.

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

## 6. Webhook Midtrans

Endpoint callback adalah `POST /billing/midtrans/notify`. Endpoint ini tidak memakai session dan dikecualikan dari CSRF; keamanannya bergantung pada signature `sha512(order_id + status_code + gross_amount + server_key)` yang diverifikasi dengan `hash_equals()` serta perbandingan nominal terhadap invoice.

- Di dashboard Midtrans, isi **Notification URL** dengan `https://domain-aplikasi/billing/midtrans/notify`.
- Gunakan URL sandbox untuk staging dan URL produksi setelah `MIDTRANS_IS_PRODUCTION=true`.
- Pastikan webhook dapat dijangkau publik. Jika belum, jalur rekonsiliasi di §4 tetap mengonfirmasi pembayaran.
- Verifikasi dengan mengirim notifikasi uji dari dashboard Midtrans. Respons `200` berisi `{"status":"ok"}`; signature salah mendapat `403`, nominal tidak cocok mendapat `422`.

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
4. Setelah trial habis (atau dengan data uji yang sesuai), jalankan scheduler, lalu tekan "Bayar via Midtrans" di `/subscription` dan selesaikan pembayaran sandbox.
5. Printer/redirect selesai, jalankan `php artisan subscriptions:reconcile-midtrans` bila webhook belum aktif. Pastikan invoice lunas, subscription aktif memakai rentang invoice tanpa periode gratis baru, dan audit tercatat dengan `tenant_id = null` serta `user_id = null`.
6. Coba akses `/platform` dengan akun tenant: harus 403.
7. Coba akun tenant `suspended`: tetap boleh membuka `/subscription` untuk membayar, tetapi 403 pada area POS.
8. Uji tampilkan halaman pada desktop dan mobile.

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
- `docs/TESTING-CHECKLIST.md` §20–§21 untuk hasil verifikasi Phase 2 dan smoke MySQL.
- `docs/BACKUP-RESTORE.md` untuk prosedur backup/restore.
- `docs/BUSINESS-RULES.md` §11–§12 untuk aturan trial, invoice, dan verifikasi pembayaran.
