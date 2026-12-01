# Database Design — POS Rumah Makan Padang

**Database yang direkomendasikan:** MySQL 8+  
**Model:** Relational database  
**Catatan:** Ini rancangan konseptual awal. Sesuaikan tipe kolom dan syntax dengan versi database yang dipakai. Semua perubahan harus melalui migration.

## 1. Prinsip desain

- Database menjadi sumber kebenaran transaksi.
- Gunakan foreign key dan constraint.
- Nominal Rupiah disimpan sebagai integer `BIGINT` (satuan Rupiah) atau fixed precision yang konsisten; jangan gunakan FLOAT/DOUBLE.
- Semua tabel menggunakan primary key yang konsisten.
- Simpan timestamp UTC secara konsisten dan tampilkan ke `Asia/Jakarta`.
- Gunakan `created_at` dan `updated_at` sesuai kebutuhan.
- Jangan hard-delete data yang telah menjadi bagian histori transaksi.
- Snapshot item dan label meja harus disimpan agar histori tidak berubah karena master data.
- Database dan schema bersifat shared untuk seluruh tenant; isolasi dilakukan lewat kolom `tenant_id`, scope Eloquent, dan konteks tenant di server.
- Semua query tabel milik tenant harus fail-closed: tanpa konteks tenant, query/create ditolak.
- `users` dan `audit_logs` boleh memiliki `tenant_id = null` untuk akun/aksi platform; tabel bisnis lainnya wajib memiliki tenant.
- FK `tenant_id` memakai `RESTRICT` agar tenant tidak terhapus saat masih ada histori. Migration `2026_11_27_000005` melepas dan memasang kembali FK sebelum/sesudah `change()` agar portabel di MySQL.
- Backfill tenant legacy mengasumsikan database sebelum Phase 1 hanya berisi satu usaha; bila tidak, pemetaan per usaha harus dilakukan sebelum migration dijalankan.

## 2. Entitas dan kolom utama

### tenants

- `id`
- `name`
- `slug` (unique)
- `business_type` nullable
- `owner_user_id` nullable FK users
- `email`, `phone`, `address`, `logo_path` nullable
- `status` (`active`, `suspended`, `inactive`)
- `timezone`, `currency`
- `created_at`, `updated_at`

Tenant awal hasil migrasi data lama memakai slug `rm-salero-basamo-jati` dan berstatus `active` (grandfathered).

### platform_admins

- `id`
- `user_id` unique FK users
- `role` (default `super_admin`)
- `created_by` nullable FK users
- `created_at`, `updated_at`

Super Admin adalah akun platform tanpa tenant, terpisah dari role `owner` di dalam tenant.

### users

- `id`
- `tenant_id` nullable FK tenants (null hanya untuk akun platform)
- `name`
- `username` (unique global)
- `email` (nullable, unique global jika diisi)
- `password`
- `role_id`
- `is_active`
- `created_at`, `updated_at`

Gunakan fasilitas autentikasi Laravel dan jangan menyimpan password asli.

### roles

- `id`
- `name` (unique)
- `created_at`, `updated_at`

### permissions (opsional bila RBAC granular)

- `id`
- `name` (unique)
- `description`

### role_permissions (opsional bila RBAC granular)

- `role_id`
- `permission_id`
- unique pair (`role_id`, `permission_id`)

Untuk MVP, policy/gate Laravel dapat dimulai dengan tiga role, tetapi permission granular lebih mudah dikembangkan bila tindakan sensitif memerlukannya.

Seluruh tabel bisnis di bawah ini (`categories`, `products`, `product_variants`, `dining_tables`, `shifts`, `orders`, `order_items`, `payments`, `subscriptions`, `subscription_invoices`, `subscription_payments`) memiliki `tenant_id` NOT NULL FK `tenants`. Unique constraint yang sebelumnya global kini diskop per tenant. `subscription_plans` adalah katalog platform-wide dan sengaja tidak memiliki `tenant_id`.

### categories

- `id`
- `name`
- `is_active`
- `sort_order`
- `created_at`, `updated_at`

Nama kategori sebaiknya unik sesuai kebijakan usaha.

### products

- `id`
- `category_id`
- `name`
- `description` nullable
- `unit` (contoh: potong, porsi, gelas)
- `image_path` nullable — path relatif pada disk `public`, bukan binary gambar dan bukan URL absolut
- `is_active`
- `is_available`
- `created_at`, `updated_at`
- `deleted_at` nullable bila menggunakan soft delete

Produk historis tidak dihapus permanen. Satu produk memiliki maksimal satu gambar utama. Variasi memakai gambar produk yang sama. File gambar tidak disimpan di database dan tidak dihapus saat produk hanya dinonaktifkan atau di-soft-delete.

### product_variants

- `id`
- `product_id`
- `name`
- `price` BIGINT UNSIGNED atau tipe nominal fixed precision
- `is_default`
- `is_active`
- `is_available`
- `created_at`, `updated_at`

Aturan:
- Satu produk minimal mempunyai satu variasi aktif/default untuk dijual.
- Variasi harus terkait dengan produk yang benar.
- Harga tidak boleh negatif.
- Jika produk mempunyai beberapa variasi aktif, kasir harus memilih variasi.

### dining_tables

- `id`
- `table_number` (unique dalam satu lokasi)
- `label` nullable
- `is_active`
- `created_at`, `updated_at`

Status meja diturunkan dari order aktif, bukan menjadi sumber data terpisah.

### shifts

- `id`
- `cashier_id` FK users
- `opening_cash` BIGINT
- `expected_cash` BIGINT nullable
- `actual_cash` BIGINT nullable
- `difference` BIGINT nullable
- `status` (`OPEN`, `CLOSED`)
- `opened_at`
- `closed_at` nullable
- `created_at`, `updated_at`

Jika satu shift aktif per kasir diwajibkan, enforce dalam service dengan lock/constraint yang sesuai.

Catatan implementasi Phase 5: tabel `shifts` dibuat oleh migration `2026_11_17_000008_create_shifts_table.php`. Aturan satu shift aktif per kasir saat ini dijamin oleh `ShiftService` dengan transaction + row lock pada `users` dan pengecekan status `OPEN`; bukan partial unique index karena tidak tersedia secara portabel di SQLite/MySQL pada level yang sama. `difference` bertanda tangan (bukan unsigned) agar selisih negatif dapat disimpan.

### orders

- `id`
- `order_number` (unique)
- `order_type` (`DINE_IN`, `TAKEAWAY`)
- `dining_table_id` nullable FK dining_tables
- `table_label_snapshot` nullable
- `cashier_id` FK users
- `shift_id` nullable FK shifts
- `status` (`OPEN`, `AWAITING_PAYMENT`, `PAID`, `VOIDED`)
- `subtotal` BIGINT
- `discount` BIGINT
- `tax` BIGINT
- `service_charge` BIGINT
- `total` BIGINT
- `notes` nullable
- `created_at`, `updated_at`
- `paid_at` nullable
- `voided_at` nullable
- `voided_by` nullable FK users
- `void_reason` nullable

Constraint/aturan:
- DINE_IN wajib memiliki `dining_table_id`.
- TAKEAWAY tidak memiliki `dining_table_id`.
- Total tidak boleh negatif.
- Order Paid tidak dapat diubah itemnya melalui alur biasa.
- `table_label_snapshot` mempertahankan label meja saat order dibuat.

Catatan implementasi Phase 3 dan Phase 5:
- Kolom `shift_id` ditambahkan pada Phase 5 oleh migration `2026_11_17_000009_add_shift_id_to_orders_table.php`, beserta index `orders(shift_id, status)` dan `orders(status, paid_at)`.
- Kolom `discount`, `tax`, `service_charge`, `paid_at`, `voided_at`, `voided_by`, dan `void_reason` sudah disiapkan sesuai rancangan ini, tetapi belum dipakai sebelum alur checkout/pembayaran diimplementasikan.
- Pembuatan order aktif menggunakan row lock pada `dining_tables` dan pengecekan status dalam satu transaction untuk mencegah dua order aktif pada meja yang sama.

### order_items

- `id`
- `order_id` FK orders
- `product_id` nullable FK products (dapat nullable untuk menjaga histori bila master dihapus melalui kebijakan tertentu)
- `product_variant_id` nullable FK product_variants
- `product_name_snapshot`
- `variant_name_snapshot`
- `unit_snapshot`
- `price_snapshot` BIGINT
- `quantity` DECIMAL atau integer sesuai kebijakan satuan; tentukan apakah item dapat dijual pecahan. Default MVP: integer positif.
- `subtotal` BIGINT
- `notes` nullable
- `created_at`, `updated_at`

Snapshot diperlukan agar nama/harga transaksi lama tidak berubah ketika master produk diperbarui.

### payments

- `id`
- `order_id` FK orders
- `payment_number` unique
- `idempotency_key` unique
- `payment_method` (`CASH`, `QRIS`, `TRANSFER`, `DEBIT`)
- `amount` BIGINT
- `received_amount` BIGINT nullable
- `change_amount` BIGINT default 0
- `status` (`PAID`, `FAILED`, `VOIDED` atau status lain sesuai implementasi)
- `processed_by` FK users
- `created_at`, `updated_at`

MVP menggunakan satu pembayaran penuh per order. Tambahkan unique constraint pada `order_id` bila kebijakan satu payment per order dikunci. Jika ada rencana multi-payment, jangan pasang constraint itu; implementasikan agregasi payment dan status order dengan benar.

Catatan implementasi Phase 4:
- Kebijakan satu payment per order dikunci: `order_id` dan `payment_number` unique per tenant, sedangkan `idempotency_key` tetap unique global sesuai `BUSINESS-RULES.md` §6.10.
- Migration `2026_11_27_000004` melepas FK `order_id` dan `tenant_id` sebelum mengganti index unique, lalu memasangnya kembali. Di MySQL, composite unique `(tenant_id, order_id)` juga menjadi index pendukung FK `tenant_id`, sehingga `down()` harus melepas FK tersebut pada `payments`, `orders`, `dining_tables`, dan `categories` sebelum drop index. Index biasa `payments(order_id)` disiapkan agar FK `order_id` tetap memiliki index pendukung.
- `amount` dihitung backend dari `order_items` dan `orders.total`; browser tidak mengirim nominal final.
- `received_amount` dan `change_amount` hanya diisi untuk `CASH`; metode lain menyimpan `received_amount = null`.
- Payment, `orders.status = PAID`, dan `paid_at` ditulis dalam satu transaction dengan lock pada baris order.
- Receipt dibaca dari `order_items` snapshot dan payment tersimpan; cetak ulang tidak membuat payment.
- Tabel `business_settings` dibuat pada Phase 1 fondasi multi-tenant. Pemakaiannya sebagai sumber nama usaha di struk akan disambungkan pada fase berikutnya.

### business_settings

Konfigurasi usaha disimpan satu record per tenant:

- `id`
- `tenant_id` unique FK tenants
- `business_name`
- `address` nullable
- `phone` nullable
- `logo_path` nullable
- `receipt_footer` nullable
- `tax_enabled`
- `tax_rate` (unsigned integer, basis poin)
- `service_charge_enabled`
- `service_charge_rate` (unsigned integer, basis poin)
- `created_at`, `updated_at`

Model `BusinessSetting` memakai scope `BelongsToTenant`; `tenant_id` tidak boleh masuk lewat mass assignment.

Batasi perubahan konfigurasi finansial berdasarkan permission dan audit. Jangan mengaktifkan pajak/biaya layanan tanpa keputusan pemilik.

### subscription_plans

Katalog paket bersifat platform-wide, tanpa `tenant_id`:

- `id`
- `name` (unique)
- `code` (unique, huruf kecil/angka/strip)
- `description` nullable
- `price` BIGINT UNSIGNED — nominal Rupiah per periode
- `interval_months` (default 1, 1–24)
- `is_active` (default true)
- `sort_order` (default 0)
- `created_at`, `updated_at`

Diinput dan dikelola Super Admin. Harga paket adalah sumber kebenaran nominal invoice baru, tetapi bukan sumber kebenaran invoice lama yang sudah menyimpan snapshot.

### subscriptions

Satu record per tenant (`tenant_id` unique):

- `id`
- `tenant_id` unique FK tenants (`RESTRICT`)
- `plan_id` FK subscription_plans (`RESTRICT`)
- `status` (`trialing`, `active`, `past_due`, `expired`, `canceled`, `suspended`; default `trialing`)
- `trial_ends_at` nullable
- `current_period_start`, `current_period_end`, `grace_until` nullable
- `grandfathered` (default false)
- `cancelled_at` nullable
- `created_at`, `updated_at`
- Index: `(status, current_period_end)`, `(status, trial_ends_at)`, `(status, grace_until)`

Tenant lama memakai `grandfathered = true` dan tidak diproses generator invoice. `current_period_*` diisi dari invoice yang disetujui, bukan dari periode baru gratis.

### subscription_invoices

- `id`
- `tenant_id` FK tenants (`RESTRICT`)
- `subscription_id` FK subscriptions (`RESTRICT`)
- `plan_id` FK subscription_plans (`RESTRICT`)
- `invoice_number` unique
- `plan_name` — snapshot nama paket
- `amount` BIGINT UNSIGNED — snapshot nominal
- `period_start`, `period_end`, `due_at`, `reminder_sent_at` (dateTime)
- `status` (`pending`, `awaiting_payment`, `paid`, `failed`, `expired`, `canceled`, `refunded`; default `pending`)
- `rejection_note` nullable
- `created_at`, `updated_at`
- Unique `(subscription_id, period_start)`; index `(tenant_id, status)`

Unique komposit mencegah dua invoice untuk periode yang sama walaupun scheduler dijalankan ulang. Snapshot menjaga histori tetap benar saat paket diperbarui.

### subscription_payments

Terpisah dari tabel `payments` POS; tidak menyimpan `order_id`:

- `id`
- `tenant_id` FK tenants (`RESTRICT`)
- `invoice_id` FK subscription_invoices (`RESTRICT`)
- `payment_number` unique
- `amount` BIGINT UNSIGNED — selalu diisi backend dari `subscription_invoices.amount`
- `payment_method` default lama `TRANSFER`; konfirmasi otomatis memakai `xendit`/`midtrans` pada kolom `gateway`
- `gateway` nullable (`xendit`, `midtrans`), `gateway_order_id` unique nullable — referensi yang dikirim ke gateway
- `gateway_checkout_id` unique nullable — ID Payment Session Xendit
- `gateway_reference` unique nullable — ID transaksi gateway setelah dikonfirmasi
- `gateway_status` nullable, `gateway_checked_at` nullable, `gateway_redirect_url` nullable
- `proof_path` nullable — hanya histori manual lama, tidak dipakai alur baru
- `note` nullable
- `status` (`pending`, `paid`, `failed`, `expired`, `canceled`, `refunded`; default `pending`)
- `submitted_at`, `verified_at`, `paid_at` nullable
- `verified_by` nullable FK users (`NULL ON DELETE`; null untuk konfirmasi otomatis)
- `rejection_reason` nullable
- `created_at`, `updated_at`
- Index: `(tenant_id, status)`, `(invoice_id, status)`, `(gateway, status)`, `paid_at`; unique `gateway_order_id` dan `gateway_reference`

`gateway_order_id` unik per percobaan. Unique `gateway_checkout_id` dan `gateway_reference` serta status terminal mencegah webhook berulang membuat payment ganda. Pembayaran yang gagal tetap dipertahankan sebagai histori; pembayaran ulang membuat baris baru dengan `gateway_order_id` berbeda.

Status lama dipetakan oleh migrasi `2026_11_30_000001`: `trial→trialing`, `cancelled→canceled`, invoice `unpaid→pending`, `pending_verification→awaiting_payment`, `rejected→failed`, dan payment `rejected→failed`. Tabel lama tetap dipakai; tidak ada pembuatan tabel baru untuk status.

### payment_gateway_transactions

Jejak transaksi gateway untuk rekonsiliasi. Tidak menyimpan payload mentah, kartu, atau CVV.

- `id`
- `tenant_id`, `subscription_payment_id` nullable FK (`NULL ON DELETE`)
- `gateway`, `reference_id`, `type`, `status`
- `gateway_transaction_id`, `gateway_checkout_id`, `channel`, `currency` nullable
- `amount` BIGINT UNSIGNED nullable, `occurred_at` nullable
- `created_at`, `updated_at`
- Unique `(gateway, reference_id, type)`; index `(gateway, status)` dan `gateway_transaction_id`

### payment_webhook_events

Event log webhook untuk deduplikasi, audit, dan diagnosis. Tidak menyimpan payload penuh.

- `id`
- `gateway`, `event_key` unique, `event_type`, `resource_id` nullable
- `tenant_id`, `subscription_payment_id` nullable FK (`NULL ON DELETE`)
- `status` (`processing`, `processed`, `ignored`, `rejected`, `failed`)
- `gateway_status`, `currency`, `amount`, `response_code`, `error_message`, `received_at`, `processed_at` nullable
- `created_at`, `updated_at`
- Index `(gateway, status)` dan `(subscription_payment_id, created_at)`

### platform_settings

Konfigurasi platform yang diubah Super Admin.

- `id`
- `key` unique — `billing.grace_days` menjadi kunci masa tenggang
- `value` nullable
- `created_at`, `updated_at`

Nilai default masa tenggang berasal dari `BILLING_GRACE_DAYS` (5 hari) dan dibatasi 1–30 hari oleh aplikasi.

### audit_logs

- `id`
- `tenant_id` nullable FK tenants (null untuk aksi platform)
- `user_id` nullable FK users
- `action`
- `entity_type`
- `entity_id` nullable
- `description` atau metadata JSON yang aman
- `ip_address` nullable sesuai kebijakan privasi
- `created_at`

Jangan simpan password, token, atau rahasia lain di audit log. Audit aksi Super Admin ditulis eksplisit dengan `tenant_id = null` melalui `AuditLog::recordPlatform()` dan tetap tidak terlihat oleh query tenant.

## 3. Relasi utama

```mermaid
erDiagram
    TENANTS ||--o{ USERS : owns
    TENANTS ||--o{ BUSINESS_SETTINGS : configures
    TENANTS ||--o{ AUDIT_LOGS : records
    ROLES ||--o{ USERS : assigns
    USERS ||--o| PLATFORM_ADMINS : promoted_to
    SUBSCRIPTION_PLANS ||--o{ SUBSCRIPTIONS : subscribed_by
    TENANTS ||--o| SUBSCRIPTIONS : has
    SUBSCRIPTIONS ||--o{ SUBSCRIPTION_INVOICES : billed_by
    SUBSCRIPTION_PLANS ||--o{ SUBSCRIPTION_INVOICES : priced_by
    SUBSCRIPTION_INVOICES ||--o{ SUBSCRIPTION_PAYMENTS : settled_by
    USERS ||--o{ SUBSCRIPTION_PAYMENTS : verifies
    TENANTS ||--o{ CATEGORIES : owns
    CATEGORIES ||--o{ PRODUCTS : groups
    PRODUCTS ||--|{ PRODUCT_VARIANTS : offers
    USERS ||--o{ SHIFTS : opens
    USERS ||--o{ ORDERS : creates
    SHIFTS ||--o{ ORDERS : contains
    DINING_TABLES ||--o{ ORDERS : assigned_to
    ORDERS ||--|{ ORDER_ITEMS : contains
    PRODUCTS ||--o{ ORDER_ITEMS : referenced_by
    PRODUCT_VARIANTS ||--o{ ORDER_ITEMS : selected_as
    ORDERS ||--o| PAYMENTS : paid_by
    USERS ||--o{ PAYMENTS : processes
    USERS ||--o{ AUDIT_LOGS : performs
```

Diagram menunjukkan relasi konseptual. FK pada histori item boleh memakai strategi penghapusan/nullable yang menjaga snapshot, bukan cascade delete dari master ke order item.

## 4. Indeks yang disarankan

- `users.username` unique.
- `users.email` unique jika digunakan.
- `products(category_id, is_active, is_available)` untuk katalog.
- `product_variants(product_id, is_active, is_available)`.
- `categories(tenant_id, name)` unique.
- `dining_tables(tenant_id, table_number)` unique.
- `orders(tenant_id, order_number)` unique.
- `orders(status, created_at)`.
- `orders(status, paid_at)` untuk laporan.
- `orders(cashier_id, created_at)`.
- `orders(shift_id, status)`.
- `order_items(order_id)`.
- `order_items(product_id, product_variant_id)`.
- `payments(tenant_id, order_id)` unique (satu payment per order per tenant).
- `payments(tenant_id, payment_number)` unique.
- `payments.idempotency_key` unique global.
- `subscriptions.tenant_id` unique; `subscriptions(status, current_period_end)`, `subscriptions(status, trial_ends_at)`.
- `subscription_invoices(subscription_id, period_start)` unique; `subscription_invoices(tenant_id, status)`.
- `subscription_payments(tenant_id, status)`, `subscription_payments(invoice_id, status)`.
- `subscription_plans.name` unique; `subscription_plans.code` unique.
- `audit_logs(entity_type, entity_id, created_at)`.

Tinjau query aktual dengan EXPLAIN sebelum menambah indeks secara berlebihan.

## 5. Concurrency dan satu order aktif per meja

MySQL tidak otomatis menyelesaikan aturan satu order aktif per meja dengan unique index sederhana karena keunikan hanya berlaku pada subset status aktif.

Pola implementasi yang disarankan:
1. Mulai database transaction.
2. Ambil row `dining_tables` dengan `SELECT ... FOR UPDATE` melalui ORM/DB layer.
3. Validasi meja aktif.
4. Periksa apakah ada order status `OPEN` atau `AWAITING_PAYMENT` untuk meja tersebut.
5. Jika ada, tolak atau arahkan kasir membuka order yang sudah ada.
6. Jika tidak ada, buat order aktif.
7. Commit.

Semua endpoint yang dapat membuat, memindahkan (bila kelak ada), membayar, atau membatalkan order harus mengikuti strategi lock yang konsisten. Tambahkan test concurrency/integration sejauh memungkinkan.

## 6. Atomic payment flow

1. Mulai transaction.
2. Lock row order.
3. Periksa status order masih dapat dibayar.
4. Ambil ulang item dan harga snapshot dari database.
5. Hitung ulang subtotal/biaya/total di backend.
6. Validasi metode dan nominal.
7. Periksa idempotency key.
8. Buat payment.
9. Update order menjadi `PAID` dan isi `paid_at`.
10. Commit.

Jika salah satu langkah gagal, rollback seluruh perubahan. Request ulang dengan idempotency key yang sama harus mengembalikan hasil sebelumnya atau respons aman tanpa membuat payment kedua.

## 7. Laporan dan perhitungan

- Omzet berdasarkan order `PAID` dan `paid_at`.
- Item terlaris dihitung dari `order_items` milik order Paid.
- Metode pembayaran berasal dari payment berhasil.
- Batas tanggal laporan dihitung dalam `Asia/Jakarta` lalu dikonversi konsisten ke timezone penyimpanan (`config('app.timezone')`, saat ini `Asia/Jakarta`). `ResolveDateRange` melakukan konversi ini agar query tetap benar bila konfigurasi timezone aplikasi berubah.
- Open/Awaiting Payment/Voided tidak dihitung omzet.

Catatan implementasi Phase 5: laporan dan export CSV tidak menambah tabel agregat. Angka dihitung dari `orders`, `payments`, `order_items`, dan `shifts` pada saat request. Riwayat memakai filter `view=active|history`; `history` hanya menampilkan `PAID` dan `VOIDED`, sedangkan `active` menampilkan `OPEN` dan `AWAITING_PAYMENT`.

Catatan implementasi Phase 2:

- Migration `2026_11_28_000001_create_subscription_billing_tables.php` membuat keempat tabel langganan. `down()` menghapus `subscription_payments` → `subscription_invoices` → `subscriptions` → `subscription_plans` sesuai urutan dependensi FK.
- Tabel langganan mengikuti scope `BelongsToTenant` yang sama dengan tabel bisnis lain; kode platform wajib memakai `withoutGlobalScope('tenant')` secara eksplisit.
- `subscription_plans` sengaja tanpa tenant scope karena katalog bersifat global.
- Payment POS (`payments`) dan payment langganan (`subscription_payments`) tidak di-join dalam query omzet; keduanya memakai `payment_number` yang berbeda dan tabel terpisah.
- Verifikasi up → down → up migration berhasil pada SQLite isolat. Smoke MySQL belum dijalankan karena client `mysql` tidak tersedia.

## 8. Hal yang belum dikunci

- Apakah item boleh mempunyai quantity pecahan (misalnya setengah porsi)? Default: tidak.
- Apakah satu order boleh memakai lebih dari satu payment method? Default: tidak.
- Apakah order Paid dapat direfund pada MVP? Default: belum; koreksi harus terotorisasi dan diaudit.
- Apakah perlu tabel `order_events` terpisah untuk riwayat perubahan status? Direkomendasikan jika audit order perlu lebih rinci daripada `audit_logs` umum.
- Apakah aplikasi hanya satu lokasi? Default: ya. Multi-cabang memerlukan `business_locations` dan relasi data yang lebih luas.
