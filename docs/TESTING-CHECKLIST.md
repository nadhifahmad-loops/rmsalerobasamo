# Testing Checklist — POS Rumah Makan Padang

Gunakan checklist ini pada setiap fase. Catat hasil, environment, data uji, dan bug yang ditemukan. Jangan mencentang test yang belum benar-benar dijalankan.

## 1. Authentication dan authorization

- [ ] Login dengan kredensial valid berhasil.
- [ ] Login dengan password salah ditolak dengan pesan aman.
- [ ] Akun nonaktif tidak dapat login.
- [ ] Logout mengakhiri session.
- [ ] User tanpa login tidak dapat mengakses halaman/endpoint internal.
- [ ] Kasir tidak dapat mengakses endpoint pengelolaan user.
- [ ] Kasir tidak dapat mengubah harga master melalui request langsung.
- [ ] Kasir tidak dapat membatalkan Paid order tanpa permission.
- [ ] Admin/Owner hanya dapat melakukan aksi sesuai permission.
- [ ] Rate limit login bekerja.

## 2. Catalog dan variasi

- [ ] Admin dapat membuat kategori.
- [ ] Admin dapat membuat produk.
- [ ] Admin dapat membuat satu variasi default.
- [ ] Admin dapat membuat beberapa variasi dengan harga berbeda.
- [ ] Kasir wajib memilih variasi jika lebih dari satu pilihan tersedia.
- [ ] Variasi nonaktif tidak dapat dipilih.
- [ ] Produk habis/nonaktif tidak dapat ditambahkan ke order baru.
- [ ] Harga negatif ditolak.
- [ ] Perubahan harga master tidak mengubah order item lama.
- [ ] Produk yang memiliki histori tidak dapat dihapus permanen.

## 3. Meja dan concurrency

- [ ] Meja aktif terlihat di daftar.
- [ ] Meja nonaktif tidak tersedia untuk order baru.
- [ ] Kasir dapat memilih meja tersedia.
- [ ] DINE_IN tanpa meja ditolak backend.
- [ ] TAKEAWAY dengan meja ditolak atau dinormalisasi sesuai kontrak.
- [ ] Membuat order kedua untuk meja yang sama ditolak.
- [ ] Dua request bersamaan untuk satu meja tidak menghasilkan dua Open Order.
- [ ] Meja kembali tersedia setelah order Paid.
- [ ] Meja kembali tersedia setelah order Void yang sah.
- [ ] Order aktif tetap dapat diselesaikan walau meja dinonaktifkan setelah order dibuat.

## 4. Open Order

- [ ] Kasir dapat membuat DINE_IN Open Order.
- [ ] Order tersimpan di database.
- [ ] Refresh browser tidak menghilangkan order.
- [ ] Navigasi ke halaman lain tidak menghilangkan order.
- [ ] Kasir dengan permission dapat membuka order yang sedang aktif.
- [ ] Kasir dapat menambah item sebelum Paid.
- [ ] Kasir dapat mengubah quantity sebelum Paid.
- [ ] Kasir dapat menghapus item sebelum Paid sesuai aturan.
- [ ] Produk/variasi yang sudah tidak tersedia ditangani sesuai aturan saat add item.
- [ ] Harga snapshot item lama tidak berubah.
- [ ] Open/Awaiting Payment tidak masuk omzet.
- [ ] Order Paid tidak dapat diubah itemnya melalui endpoint biasa.

## 5. Perhitungan

- [ ] Subtotal item = harga snapshot × quantity.
- [ ] Subtotal order adalah jumlah subtotal item.
- [ ] Total menghitung diskon, pajak, dan service charge sesuai konfigurasi.
- [ ] Total tidak negatif.
- [ ] Nominal besar tidak menyebabkan overflow.
- [ ] Nilai dari browser yang dimanipulasi diabaikan/dihitung ulang backend.
- [ ] Perubahan harga master tidak memengaruhi item yang sudah tersimpan.
- [ ] Semua tampilan nominal menggunakan format Rupiah secara konsisten.

## 6. Payment

- [ ] Tunai dengan nominal tepat berhasil.
- [ ] Tunai dengan nominal lebih besar menghitung kembalian.
- [ ] Tunai dengan nominal kurang ditolak.
- [ ] QRIS manual dapat dicatat setelah konfirmasi kasir.
- [ ] Transfer/debit dicatat sesuai metode yang diaktifkan.
- [ ] Order Paid tidak dapat dibayar lagi.
- [ ] Order Voided tidak dapat dibayar.
- [ ] Double click tidak membuat dua payment.
- [ ] Retry request dengan idempotency key yang sama tidak membuat payment baru.
- [ ] Pembayaran dan update order terjadi atomic.
- [ ] Simulasikan error di tengah proses: tidak ada payment tanpa update order Paid atau sebaliknya.
- [ ] Meja dilepas setelah pembayaran commit.
- [ ] Pembayaran gagal mempertahankan order dalam status yang benar.

## 7. Receipt

- [ ] Receipt menampilkan nomor order/transaksi.
- [ ] Receipt menampilkan tanggal/waktu dan kasir.
- [ ] Receipt menampilkan tipe order dan meja bila dine-in.
- [ ] Receipt menampilkan nama/variasi, qty, harga, dan subtotal.
- [ ] Receipt menampilkan total dan metode pembayaran.
- [ ] Receipt tunai menampilkan uang diterima dan kembalian.
- [ ] Layout cetak 58 mm diperiksa dengan printer nyata.
- [ ] Layout cetak 80 mm diperiksa dengan printer nyata.
- [ ] Cetak ulang tidak membuat payment baru.
- [ ] Printer tidak tersedia menghasilkan feedback yang jelas.

## 8. Riwayat dan laporan

- [ ] Riwayat dapat dicari berdasarkan nomor.
- [ ] Filter tanggal bekerja pada batas awal/akhir hari.
- [ ] Filter kasir, tipe order, metode, dan status bekerja.
- [ ] Pagination bekerja.
- [ ] Open/Awaiting Payment tidak masuk omzet.
- [ ] Voided tidak masuk omzet.
- [ ] Paid masuk omzet berdasarkan paid_at.
- [ ] Jumlah transaksi sesuai jumlah Paid order.
- [ ] Menu terlaris menghitung item dari Paid order.
- [ ] Laporan per metode sesuai payment.
- [ ] Hari laporan mengikuti Asia/Jakarta.
- [ ] Rata-rata saat tidak ada transaksi tidak menyebabkan pembagian nol.

## 9. Shift

- [ ] Kasir membuka shift dengan modal awal valid.
- [ ] Modal awal negatif ditolak.
- [ ] Shift aktif dikaitkan dengan order yang dibuat.
- [ ] Pembayaran tunai menambah expected cash.
- [ ] Pembayaran non-tunai tidak menambah kas fisik.
- [ ] Kas aktual dapat dimasukkan.
- [ ] Selisih dihitung benar.
- [ ] Shift yang sudah ditutup tidak dapat dipakai untuk order baru.
- [ ] Kasir tidak dapat menutup shift milik kasir lain tanpa permission.

## 10. Responsive dan usability

Uji minimal pada viewport berikut (atau perangkat nyata yang mendekati):
- [ ] 360 × 800 mobile kecil.
- [ ] 390 × 844 mobile umum.
- [ ] 768 × 1024 tablet.
- [ ] 1024 × 768 tablet/desktop kecil.
- [ ] 1366 × 768 desktop.
- [ ] 1440 × 900 desktop.

Periksa:
- [ ] Tidak ada horizontal overflow yang tidak disengaja.
- [ ] Bottom navigation tidak menutupi konten.
- [ ] Kategori dapat digeser di mobile.
- [ ] Tombol cukup besar untuk disentuh.
- [ ] Keranjang mobile mudah ditemukan.
- [ ] Bottom sheet dapat discroll.
- [ ] Keyboard mobile tidak menutupi input nominal.
- [ ] Checkout dapat diselesaikan pada mobile.
- [ ] Status meja dapat dibedakan tanpa mengandalkan warna saja.
- [ ] Tabel riwayat/laporan memiliki presentasi mobile yang layak.
- [ ] Fokus keyboard dan label form berfungsi.

## 11. Security dan reliability

- [ ] Validasi server-side diuji dengan payload invalid.
- [ ] Authorization diuji dengan request langsung, bukan hanya UI.
- [ ] CSRF protection aktif sesuai framework.
- [ ] SQL injection/XSS baseline diperiksa.
- [ ] File upload dibatasi (jika upload tersedia).
- [ ] Secret tidak masuk repository atau frontend bundle.
- [ ] Log tidak memuat password/token.
- [ ] Error tidak mengekspos stack trace pada production.
- [ ] Database backup dapat dibuat.
- [ ] Backup dapat direstore ke environment uji.
- [ ] Migration dapat dijalankan dari database bersih.

## 12. Release gate

- [ ] Semua test kritis untuk flow login → meja → Open Order → add item → checkout → payment → receipt lulus.
- [ ] Tidak ada bug blocker/critical terbuka.
- [ ] Automated test dijalankan dan hasil disimpan.
- [ ] Build production berhasil.
- [ ] Migration dan seeder awal ditinjau.
- [ ] `.env.example` mutakhir tanpa secret.
- [ ] README setup/deploy mutakhir.
- [ ] Prosedur backup/restore tersedia.
- [ ] Uji pada perangkat/printer operasional sudah dilakukan atau keterbatasannya dinyatakan.

## 13. Status verifikasi Phase 5

Perintah dan hasil yang dijalankan sebelum Phase 5 dinyatakan selesai:

- `php artisan test --colors=never --compact` — **170 passed, 1070 assertions** (termasuk test baru Takeaway, OrderHistory, Shift, dan Report).
- `./vendor/bin/pint.bat --test` — **PASS**, 133 file.
- `npx tsc --noEmit`, `npx eslint .`, `npm run format:check` — bersih.
- `npm run build` — sukses.
- `migrate:fresh` → `migrate:rollback --step=2` → `migrate` pada SQLite isolat — sukses untuk migration `000008` dan `000009`.
- Smoke HTTP 32/32 langkah: login kasir → buka shift → takeaway → bayar tunai → retry idempotency → riwayat/filter/detail → tutup shift → authorization negatif → login admin → laporan → export CSV.
- Integritas DB smoke: `fk_violations=0`, satu order `PAID` takeaway dengan `shift_id`, `subtotal=total=sum_items=50000`, `paid_at` terisi, snapshot harga tersimpan, `expected_cash=150000`, `actual_cash=149000`, `difference=-1000`, audit `shifts.opened`, `shifts.closed`, `orders.created`, `orders.paid`, `payments.created` tercatat, dan ringkasan laporan sama dengan CSV.

Keterbatasan yang masih terbawa ke Phase 6: desktop browser tidak terhubung sehingga pemeriksaan viewport 360×800 sampai 1440×900 dilakukan melalui review kelas responsif, bukan screenshot perangkat; printer thermal 58/80 mm nyata belum diuji; koneksi MySQL lokal tidak tersedia saat verifikasi sehingga smoke memakai SQLite isolat tanpa mengubah `.env`.

## 14. Status verifikasi Phase 6

Perintah dan hasil yang dijalankan pada 18 November 2026:

- `php artisan test --colors=never --compact` — **172 passed, 1092 assertions**.
- `./vendor/bin/pint.bat --test` — **PASS**, 134 file setelah perbaikan style `bootstrap/app.php`.
- `npx tsc --noEmit`, `npx eslint .`, `npm run format:check` — bersih setelah dependency frontend dipulihkan.
- `npm run build` — sukses, Vite 6.4.6, 2043 modules.
- `composer audit --locked --no-dev --format=summary` — **No security vulnerability advisories found**.
- `npm audit fix --omit=dev` — menghapus advisory high/moderate pada `axios`, `@babel/*`, `form-data`, dan `shell-quote`.
- `npm install` — memulihkan dev dependency yang ikut terhapus saat audit fix dengan `--omit=dev`.
- `npm audit --omit=dev --audit-level=high` — masih melaporkan 5 high pada rantai `picomatch` → `vite` → `laravel-vite-plugin`. Perbaikan otomatisnya memaksa downgrade breaking ke `laravel-vite-plugin@0.2.4`, sehingga tidak dijalankan. Risiko ini hanya pada toolchain build frontend, bukan runtime aplikasi yang dikirim ke browser.
- `php scripts/verify-backup-restore.php` dengan source SQLite isolat — **RESULT=OK**, 20 baris, checksum sumber `84ce84fe…c4cbd2` sama dengan checksum restore, `fk_violations=0`.
- Migration `000001`–`000009` berhasil dijalankan dari database SQLite kosong pada proses restore di atas.
- `migrate:fresh` → `migrate:rollback --step=9` → `migrate` pada SQLite isolat — sukses untuk seluruh migration.
- Middleware `EnsureUserIsActive` diuji dengan skenario akun dinonaktifkan setelah login; sesi dicabut dan pengguna diarahkan ke login dengan pesan `auth.inactive`.
- Optimasi `ReportService` diuji dengan dua shift dan pembayaran tunai/QRIS; kas diharapkan masing-masing shift tetap benar dengan satu query agregat.

Bug yang ditemukan dan diperbaiki selama Phase 6:

- Test rekap shift gagal setelah pergantian tanggal karena fixture memakai `now()`; sekarang memakai `opened_at` eksplisit di dalam periode uji.
- Akun nonaktif masih bisa memakai session aktif; sekarang dicabut oleh middleware.
- Laporan melakukan query per shift untuk expected cash; sekarang memakai satu query `GROUP BY orders.shift_id`.

Keterbatasan yang tetap terbuka:

- Printer thermal 58/80 mm nyata belum diuji; stylesheet cetak sudah ditinjau tetapi belum diverifikasi dengan perangkat.
- Pengujian responsive nyata pada smartphone/tablet belum dilakukan; review masih berbasis breakpoints dan struktur layout.
- MySQL lokal sudah diperbaiki dengan menjalankan seluruh migration yang pending. Verifikasi backup/restore tetap memakai source SQLite isolat agar tidak bergantung pada ketersediaan MySQL; prosedur `mysqldump` untuk produksi tetap didokumentasikan.
- 5 advisory high pada toolchain build frontend masih terbuka karena perbaikannya membutuhkan downgrade breaking; perlu dipantau saat upgrade Vite/Laravel plugin berikutnya.

## 15. Verifikasi data dummy lokal

Data dummy dibuat untuk memudahkan smoke alur end-to-end di lingkungan lokal, bukan untuk produksi. Perintah dan hasil yang dijalankan:

- `php artisan db:seed --class=DemoDataSeeder --no-interaction` — sukses; katalog Padang, 12 meja, dan transaksi contoh terbentuk.
- `php artisan db:seed --class=DemoDataSeeder --no-interaction` dijalankan ulang — sukses, tidak menambah data duplikat (idempoten).
- `php scripts/verify-demo-data.php` — **RESULT=OK**: 5 kategori, 26 produk, 52 variasi, 12 meja, 4 shift total (3 shift dummy; 1 shift OPEN milik kasir lain sudah ada sebelumnya), 10 order, 25 order item, 7 payment, 24 audit log.
- Pemeriksaan integritas dummy: jumlah payment sama dengan order `PAID`, nominal payment sama dengan `order.total`, `sum(order_items.subtotal) = order.total`, idempotency key dan nomor order unik, tidak ada kasir dengan lebih dari satu shift `OPEN`, dan `expected_cash`/`difference` shift tertutup sesuai rumus kas tunai.
- `php artisan test --colors=never --compact` setelah seeding — **172 passed, 1092 assertions**.
- `./vendor/bin/pint.bat --test` — **PASS**, 140 file.

Seeder dummy tidak dipanggil oleh `DatabaseSeeder` dan menolak dijalankan saat `APP_ENV=production`. Prosedur lengkap ada di `README.md` bagian “Data dummy lokal (opsional)”.

## 16. Verifikasi identitas visual dan theme

Pembaruan branding tidak mengubah schema, business logic, auth, role, route, atau API contract. Token didefinisikan sekali di `resources/css/app.css`; logo PNG resmi dipakai di sidebar, header mobile, login, favicon, dan struk.

Perintah dan hasil yang dijalankan:

- `npm run build` — sukses, Vite 6.4.6, 2042 modules.
- `npx tsc --noEmit` — bersih.
- `npx eslint .` — bersih.
- `npm run format:check` — bersih setelah Prettier dijalankan pada file yang terdampak.
- `./vendor/bin/pint.bat --test` — **PASS**, 140 file.
- `php artisan test --colors=never --compact` — **172 passed, 1092 assertions**, mencakup login, katalog/POS, item/keranjang, checkout/pembayaran, struk, meja, dashboard, riwayat, shift, laporan, profil, dan pengguna.
- `Invoke-WebRequest http://127.0.0.1:8000/login` — **200**, tautan favicon PNG resmi ditemukan, tidak ada referensi `logo.svg` bawaan.
- Pemeriksaan bundle produksi — path `logo-salero-basamo-jati.png` ditemukan pada chunk `app-layout` dan `login`; nilai token `#d50112`, `#b9000f`, `#fdce02`, `#faf9f6`, `#211d1b`, `#746e68`, `#e9e4dd`, `#fff0f1`, dan `#fff8d9` ditemukan pada CSS hasil build.
- `grep` pada `resources/` — tidak ada lagi `border-gray-300`, `border-amber-500`, `text-neutral-600`, `text-red-600`, `hsl(var(--sidebar-...))`, atau `bg-neutral-*` pada komponen aplikasi yang terdampak. Warna hardcoded tersisa hanya pada definisi token dan stylesheet cetak struk yang memang berdiri sendiri.

Keterbatasan pada verifikasi ini:

- Browser desktop tidak terhubung ke sesi agent, jadi console browser dan screenshot viewport nyata tidak dapat diperiksa; tidak ada backend error pada 172 test dan halaman login merespons 200.
- Responsive desktop/tablet/mobile masih diverifikasi melalui review struktur dan kelas Tailwind, bukan perangkat fisik.
- Logo asli berukuran 1774×887 (rasio 2:1) dipasang dengan `object-contain`; tidak ada versi simbol terpisah, sehingga favicon memakai PNG yang sama sesuai aturan “apabila tersedia”.

## 17. Verifikasi katalog visual dan foto produk

Perubahan ini menambah `products.image_path` nullable, disk `public` untuk file, kartu katalog visual, dialog variasi, dan lifecycle foto. Tidak ada perubahan harga, variasi, snapshot order, auth, role, atau alur pembayaran.

Perintah dan hasil yang dijalankan:

- `php artisan migrate:status` — kolom baru tercatat **Pending** sebelum migrasi.
- `php artisan migrate --force` — `2026_11_18_000001_add_image_path_to_products_table` **DONE**; tidak ada `migrate:fresh` dan tidak ada data existing yang dihapus.
- `php artisan storage:link` — symlink `public/storage` → `storage/app/public` berhasil dibuat.
- `php artisan test --filter=ProductImageTest --colors=never` — **8 passed, 57 assertions**: create dengan foto, tanpa foto, format ditolak, ukuran >5 MB ditolak, replace foto, hapus foto, simulasi upload gagal, dan authorization kasir ditolak.
- `php artisan test --colors=never --compact` — **180 passed, 1149 assertions**.
- `./vendor/bin/pint.bat --test` — **PASS**, 142 file.
- `npx tsc --noEmit` — bersih.
- `npx eslint .` — bersih.
- `npm run format:check` — bersih.
- `npm run build` — sukses, Vite 6.4.6, 2045 modules.
- `Invoke-WebRequest http://127.0.0.1:8000/images/products/placeholder.svg` — **200**, 804 byte.
- `Invoke-WebRequest http://127.0.0.1:8000/storage/products/http-check.svg` — **200**, 804 byte; berkas uji dihapus setelah pemeriksaan.
- Verifikasi Inertia: `GET /catalog` mengembalikan `products.data.0.image_url` sesuai URL disk untuk produk berfoto dan `null` untuk produk tanpa foto.

Keterbatasan yang tetap terbuka:

- Browser desktop tidak terhubung ke sesi agent, sehingga console browser, screenshot, dan interaksi sentuh nyata tidak dapat diperiksa. Responsive diverifikasi melalui struktur/kelas Tailwind dan build, bukan perangkat fisik.
- Printer thermal 58/80 mm nyata masih belum diuji.
- Tidak ada GD/Imagick/Intervention; gambar tidak di-resize di server. Validasi ukuran/dimensi dan lazy loading dipakai sebagai pengganti, tanpa menambah dependency baru.
- Belum ada uji beban dengan ratusan foto; pagination katalog tetap dipakai sehingga jumlah gambar per halaman dibatasi konfigurasi POS.

## 18. Verifikasi dummy foto produk lokal

Dummy foto dibuat sebagai ilustrasi SVG bernama produk, bukan foto raster. Ini hanya untuk data lokal dan tidak mengubah aturan upload production yang tetap membatasi JPG/PNG/WebP.

Perintah dan hasil yang dijalankan:

- `php artisan db:seed --class=DemoProductImageSeeder --force` — **INFO Seeding database**, 26 produk dummy mendapat `products.image_path` ke `products/demo/<slug>.svg`.
- `php scripts/verify-demo-data.php` — **RESULT=OK**, `products=26`, `demo_product_images=26`; seluruh path dummy memiliki file sumber dan file storage.
- `Get-ChildItem public/images/products/demo` — **26 file SVG**.
- `Get-ChildItem storage/app/public/products/demo` — **26 file SVG**.
- Parsing XML seluruh aset — **26 valid, 0 invalid**.
- Pemeriksaan teks SVG — **26/26** nama produk tertulis sesuai `CatalogSeeder`; tidak ada yang missing.
- `Invoke-WebRequest http://127.0.0.1:8000/storage/products/demo/rendang-daging.svg` — **200**, 1485 byte, `Content-Type: image/svg+xml`.
- Uji transaksional rollback pada product `Rendang Daging`: `custom_preserved=YES`, `null_backfilled=YES`, `idempotent=YES`, `restored=YES`. Foto upload custom tidak ditimpa; path kosong diisi ulang; seeder bisa dijalankan berulang; data uji dikembalikan setelah verifikasi.
- `DemoDataSeeder` sekarang memanggil `DemoProductImageSeeder`, sehingga setup dummy baru otomatis mendapat foto tanpa perintah terpisah.

Catatan: dummy SVG sengaja dibuat oleh seeder dan ditulis langsung ke disk `public`. File ini bukan hasil upload pengguna, jadi tidak melalui validasi MIME upload JPG/PNG/WebP. Tidak ada data transaksi yang diubah oleh seeder gambar ini.

## 19. Verifikasi fondasi multi-tenant Phase 1

Perintah dan hasil yang dijalankan:

- Migrasi SQLite isolat `C:\Users\LENOVO\AppData\Local\Temp\opencode\tenant-phase1-remediation.sqlite`: `php artisan migrate --force --no-ansi` — ke-5 migration tenant **DONE**, termasuk FK dilepas/dipasang ulang sebelum `change()`.
- `php artisan migrate:rollback --step=5 --force --no-ansi` — ke-5 migration tenant **DONE**.
- `php artisan db:seed --class=TenantSeeder --force --no-ansi` pada SQLite isolat `tenant-phase1-seed-check.sqlite` — **sukses**, `BusinessSetting` tetap terbaca dalam konteks tenant.
- Smoke MySQL tidak dijalankan pada verifikasi awal Phase 1 karena client `mysql` tidak tersedia; perubahan FK sengaja dibuat portabel dan diverifikasi lewat SQLite isolat. Eksekusi MySQL menyusul setelah Phase 2 dan tercatat di §21.
- `php artisan test --colors=never --compact` — **195 passed (1221 assertions)**, termasuk 15 test isolasi tenant/akses platform/audit platform baru.
- `./vendor/bin/pint.bat --test` — **passed**.
- `npx tsc --noEmit` — tanpa error.
- `npx eslint .` — tanpa error.
- `npm run format:check` — seluruh file `resources/` sesuai Prettier.
- `npm run build` — sukses, Vite 6.4.6.

Cakupan test baru: query/create/update lintas tenant ditolak, `tenant_id` tidak bisa masuk lewat mass assignment, pengaturan usaha terisolasi, order/meja/produk/variasi/kasir tenant lain ditolak, laporan tidak menghitung transaksi atau payment tenant lain, tenant suspended dan akun platform ditolak dari area POS, akun platform tetap dapat mengubah profil/password dengan audit `tenant_id = null`, idempotency key global tidak dapat dipakai tenant lain, dan hanya akun di `platform_admins` yang lolos gate `/platform` (memakai route uji sementara).

Belum diverifikasi pada Phase 1: alur registrasi trial, paket/subscription/invoice, upload bukti bayar, verifikasi Super Admin, dan halaman `/platform` karena memang belum diimplementasikan.

## 20. Verifikasi Phase 2 — registrasi, langganan, dan billing platform (catatan historis)

Perintah dan hasil yang dijalankan pada 28 November 2026:

- `php artisan test --colors=never --compact` — **209 passed (1363 assertions)**, naik dari 195 pada Phase 1.
- `./vendor/bin/pint.bat --test` — **PASS** setelah `fully_qualified_strict_types` dan `ordered_imports` diperbaiki pada `RegistrationTest.php`.
- `npx tsc --noEmit` — bersih setelah narrowing `table.active_order_id !== null` pada `route('orders.show', ...)`.
- `npx eslint .` — bersih setelah import `Link` yang tidak terpakai dihapus dari `platform/invoices/show.tsx`.
- `npm run format:check` — seluruh file `resources/` sesuai Prettier setelah 14 file diformat ulang.
- `npm run build` — sukses, Vite 6.4.6, 2063 modules.
- `git diff --check` — bersih.
- `php artisan route:list --no-ansi` — 66 route terdaftar, termasuk `/register`, `/subscription`, dan grup `/platform`.
- Migrasi SQLite isolat: `migrate:fresh` → verifikasi 4 tabel hadir → `migrate:rollback --step=1` → verifikasi 4 tabel hilang → `migrate` → verifikasi 4 tabel hadir lagi. Semua langkah **sukses** untuk `2026_11_28_000001_create_subscription_billing_tables.php`.

Cakupan test baru (14 test):

- Registrasi: tenant + owner + trial satu bulan + `business_settings` + audit dibuat atomik dan owner langsung login; username/email duplikat ditolak tanpa menyisakan tenant; kegagalan pembuatan owner menggulung tenant, pengaturan, dan subscription serta mengembalikan konteks tenant.
- Isolasi: tenant lain tidak melihat invoice tenant lokal; bukti lintas tenant menghasilkan 404 dan tidak membuat payment.
- Authorization: kasir ditolak mengunggah bukti; owner tanpa akses platform ditolak dari `/platform`; akun platform tanpa entri `platform_admins` ditolak; Super Admin diizinkan.
- Nominal: `amount` form diabaikan dan tagihan diambil dari paket di database.
- Status tenant: tenant `suspended` tetap dapat mengunggah bukti tetapi tetap 403 pada area POS.
- Verifikasi: approval ganda ditolak; periode aktif memakai rentang invoice tanpa periode gratis baru; audit platform ditulis dengan `tenant_id = null`; reject menyimpan alasan dan resubmit membuat pembayaran baru dengan invoice kembali `pending_verification`.
- Invoice: scheduler dua kali tetap satu invoice dengan nominal dan snapshot paket benar; subscription `grandfathered` tidak ditagih.
- Platform: MRR hanya dari subscription `active` dan pendapatan hanya dari payment `paid`; audit paket (create/update/toggle) dan perubahan status tenant tercatat tanpa tenant.

Bug yang ditemukan dan diperbaiki selama Phase 2:

- `SubscriptionInvoice::payments()` memakai foreign key default `subscription_invoice_id`, sehingga relasi gagal; diperbaiki menjadi eksplisit `invoice_id`.
- `UploadedFile::fake()->image()` memerlukan ekstensi GD yang tidak tersedia; test memakai `createWithContent()` dengan PNG 1×1 dari konten.
- `canContinue` berupa boolean tidak men-narrow `table.active_order_id` untuk `route()`; kondisi inline dipakai pada cabang tersebut.
- Import `Link` tidak terpakai pada detail invoice platform memicu eslint; dihapus.

Keterbatasan yang tetap terbuka:

- Smoke MySQL awalnya tertunda karena client `mysql` tidak tersedia; eksekusi dan hasilnya tercatat di §21.
- Pemeriksaan desktop/tablet/mobile masih berupa review struktur dan build produksi, bukan perangkat fisik atau screenshot browser.
- Belum ada uji konkurensi dua Super Admin yang menyetujui invoice yang sama secara bersamaan pada saat checklist ini ditulis; kemudian ditambahkan di §23.
- Belum ada notifikasi email/WhatsApp untuk invoice atau bukti yang ditolak.

## 21. Smoke MySQL dan perbaikan migration Phase 1

Dijalankan pada 29 November 2026 terhadap database lokal `padang_pos` (MySQL, `PDO` tersedia walaupun client CLI `mysql` tidak ada). Akun DB tidak memiliki hak `CREATE DATABASE`, sehingga smoke memakai database existing setelah seluruh baris di-backup ke `C:\Users\LENOVO\AppData\Local\Temp\opencode\padang_pos_backup_20261129_195428.json`.

Perintah dan hasil:

- Backup seluruh tabel: `audit_logs=52`, `categories=5`, `dining_tables=12`, `migrations=15`, `order_items=34`, `orders=18`, `payments=11`, `product_variants=52`, `products=26`, `roles=3`, `sessions=3`, `shifts=4`, `users=4`; tabel cache/jobs kosong.
- `php artisan migrate --force --no-interaction --no-ansi` — awalnya **FAIL** pada `2026_11_27_000004_scope_unique_constraints_to_tenant` karena MySQL error 1553: `Cannot drop index 'payments_order_id_unique': needed in a foreign key constraint`.
- Migration `000004` diperbaiki dengan melepas/pasang ulang FK `order_id` dan `tenant_id`, menyiapkan index biasa `payments(order_id)`, dan membuat operasi idempoten. Seluruh migration pending lalu **DONE**: `000004`, `000005`, `2026_11_28_000001`.
- Verifikasi pasca-migrasi: jumlah baris semua tabel lama sesuai backup (kecuali `migrations` yang bertambah 6 baris wajar), semua `tenant_id` bisnis terisi, tenant legacy `rm-salero-basamo-jati` berstatus `active`, empat tabel langganan hadir, index `payments_idempotency_key_unique` tetap global, FK `payments_order_id_foreign`, `payments_tenant_id_foreign`, dan `payments_processed_by_foreign` hadir — **RESULT=OK**.
- `migrate:rollback --path=database/migrations/2026_11_28_000001_create_subscription_billing_tables.php` → keempat tabel langganan hilang; `migrate --path=...` → keempat tabel hadir lagi; integritas data tetap **RESULT=OK**.
- Uji `down()`/`up()` `000004` di MySQL menemukan dua bug lanjutan: SQLite melaporkan `type` index sebagai `null` sehingga pengecekan `hasIndex(..., 'index')` gagal dan index duplikat dibuat saat `up()` diulang; MySQL memakai composite unique `(tenant_id, ...)` sebagai index pendukung FK `tenant_id` sehingga `down()` harus melepas FK pada `payments`, `orders`, `dining_tables`, dan `categories`. Keduanya diperbaiki.
- `down()`/`up()` `000004` di SQLite isolat `phase1-migration-fix.sqlite`: `migrate:fresh` → rollback terarah → `migrate` ulang — **DONE** tanpa duplikat index.
- `down()`/`up()` `000004` di MySQL dengan `--batch=5`: rollback **DONE**, migrate ulang **DONE**, verifikasi data **RESULT=OK**.
- Test regresi baru `tests/Feature/Tenant/ScopeUniqueConstraintsMigrationTest.php` — **1 passed (15 assertions)**; memastikan index dan FK kembali benar setelah `down()` lalu `up()`.
- `php artisan test --colors=never --compact` — **210 passed (1378 assertions)**, naik dari 209 setelah test regresi.
- `./vendor/bin/pint.bat --test` — **PASS**.
- `git diff --check` — bersih.

Catatan: smoke ini mengubah skema database lokal `padang_pos` dengan menambahkan migration yang memang tertunda; tidak ada baris bisnis yang dihapus atau diubah. Data produksi belum tersentuh. Uji konkurensi approval kemudian ditambahkan di §23. Pemeriksaan browser/perangkat/printer nyata tetap menjadi pekerjaan tersisa.

## 22. Smoke staging lokal dan runbook deploy (catatan historis)

Setelah commit `4041881` terpush ke `origin/main`, pemilik menyetujui asumsi akses tenant `suspended`/`inactive` apa adanya dan memilih staging lokal MySQL sebelum staging remote/produksi.

Smoke dijalankan terhadap `padang_pos` dengan skrip sementara `C:\Users\LENOVO\AppData\Local\Temp\opencode\staging_local_smoke.php`. Seluruh alur dibungkus `DB::beginTransaction()` dan di-rollback di `finally`, sehingga tidak ada data uji yang tersisa.

Hasil: **27 pemeriksaan PASS, `SMOKE=OK`**.

Cakupan:

- Paket aktif dibuat; Super Admin dengan `tenant_id = null` terdaftar di `platform_admins`.
- Registrasi tenant baru: tenant, owner aktif, `business_settings`, dan subscription trial satu bulan dibuat atomik; tenant baru tidak `grandfathered`.
- Isolasi: tenant legacy tidak melihat invoice tenant uji.
- Trial disimulasikan habis; scheduler dua kali menghasilkan tepat satu invoice (idempoten).
- Invoice memakai snapshot nama paket dan nominal dari database.
- Bukti transfer tersimpan di `storage/app/public/subscription-proofs`; nominal tidak diambil dari browser; invoice menjadi `pending_verification`.
- Super Admin menyetujui pembayaran: payment `paid`, verifier tercatat, subscription `active` dengan periode sesuai invoice, invoice `paid`, audit platform tercatat tanpa `tenant_id`, approval kedua ditolak.

Verifikasi pasca-smoke:

- `verify_mysql_smoke.php` — **RESULT=OK**; jumlah baris semua tabel lama kembali sesuai backup.
- `storage/app/public/subscription-proofs` kosong; file bukti uji dihapus.
- `CreateUserCommandTest.php` — **4 passed (11 assertions)** setelah deskripsi command diperbarui.
- `./vendor/bin/pint.bat --test` — **PASS**.
- `git diff --check` — bersih.

Dokumentasi baru/terkait: `docs/DEPLOYMENT.md` berisi runbook staging/produksi, konfigurasi `.env`, perintah deploy tanpa `route:cache` karena route memakai Closure, cron scheduler, bootstrap Super Admin, smoke browser, dan rollback. `README.md` tidak lagi menyatakan registrasi publik tidak tersedia.

Keputusan staging: staging lokal dinyatakan cukup karena pemilik tidak memiliki kartu kredit. Oracle, Render, dan Koyeb umumnya meminta kartu untuk verifikasi, sehingga tidak dipakai. Jika suatu saat nanti dibutuhkan staging remote tanpa kartu, opsi yang mungkin adalah Fly.io dengan credit awal $1 (Docker + MySQL, sementara) atau GitHub Codespaces sesuai kuota; keduanya perlu peninjauan biaya/kuota tersendiri.

## 23. Uji konkurensi approval Super Admin (catatan historis, masih dijalankan ulang)

Ditambahkan setelah penjelasan konsep billing manual kepada pemilik. Tujuannya menutup risiko dua verifier menyetujui invoice yang sama secara bersamaan.

File:

- `tests/Unit/SubscriptionApprovalConcurrencyTest.php` — test opt-in MySQL.
- `tests/Support/approval_worker.php` — worker CLI yang mem-bootstrap aplikasi dan memanggil `SubscriptionBillingService::approvePayment()`.

Test sengaja berada di `Unit` dan **tidak** memakai `RefreshDatabase`, karena `migrate:fresh` akan menghapus seluruh data pada database MySQL yang dipakai. Test otomatis **skipped** pada SQLite dan ketika flag belum disetel. Cara menjalankan:

```powershell
$env:DB_CONNECTION='mysql'; $env:DB_DATABASE='padang_pos'; $env:POS_MYSQL_CONCURRENCY_TEST='true'
php artisan test tests/Unit/SubscriptionApprovalConcurrencyTest.php --colors=never
```

Mekanisme: fixture dibuat pada koneksi `pos_concurrency` terpisah, lalu dua proses PHP diluncurkan dengan `proc_open` dan mulai bersamaan pada timestamp yang sama. Kedua worker memanggil service yang sama terhadap satu invoice.

Hasil:

- **1 passed (11 assertions)** — tepat satu worker `ok`, satu worker `ValidationException` berisi "menunggu verifikasi".
- Test mengembalikan error/exception handler bawaan setelah bootstrap Laravel; tanpa itu PHPUnit menandai test sebagai `risky`.
- Suite penuh SQLite: **1 skipped, 210 passed (1378 assertions)** — uji MySQL tidak mengganggu suite normal.
- State akhir: invoice `paid`, satu payment `paid` dengan `verified_by` admin, subscription `active`, satu audit platform dengan `tenant_id = null`.
- **Mutation check:** dengan `lockForUpdate()` sementara dihapus dari `approvePayment()`, test **FAIL** karena dua worker berhasil (`Failed asserting that 2 is identical to 1`). File service dipulihkan dari HEAD dan test kembali PASS. Ini membuktikan test benar-benar menguji lock, bukan hanya status berurutan.
- `verify_mysql_smoke.php` — **RESULT=OK**; jumlah baris tabel lama kembali sesuai backup.
- Pemeriksaan prefiks `conc-`, `CONC-`, `CONCPAY-`, `concadmin_`, dan audit platform: **0 baris tersisa**.
- Kredensial DB dilewatkan lewat environment proses worker, tidak ditulis ke file/repo, dan tidak dicetak ke log.

## 24. Verifikasi Phase 3 — pembayaran Midtrans (catatan historis, digantikan oleh §25)

Pemilik mengganti alur transfer manual (§20 dan §22 adalah catatan historis) dengan Midtrans. Auto-debit/recurring dan notifikasi email ditunda; tujuan fase ini hanya gateway + konfirmasi webhook/rekonsiliasi. Dijalankan pada 29 November 2026.

Perubahan utama:

- `app/Services/MidtransGateway.php` — satu-satunya tempat yang memanggil Snap API dan Status API; tanda tangan `sha512(order_id + status_code + gross_amount + server_key)` diverifikasi dengan `hash_equals()`.
- `SubscriptionBillingService::submitProof()` diganti `initiateGatewayPayment()`; ditambah `applyGatewayStatus()` yang menolak status terminal dan mempertahankan lock baris invoice pada `approvePayment()`/`rejectPayment()`.
- `AuditLog::recordSystem()` untuk konfirmasi tanpa akun login (`tenant_id = null`, `user_id = null`); prosedur pemulihan Super Admin tetap memakai `recordPlatform()`.
- Route `POST /subscription/invoices/{invoice}/pay` (auth + tenant + `can:manage-subscription`) dan `POST /billing/midtrans/notify` (tanpa auth, dikecualikan CSRF).
- `subscriptions:reconcile-midtrans {--days=7}` dijadwalkan hourly dengan `withoutOverlapping()`; menjadi jalur konfirmasi utama karena staging lokal belum punya URL publik.
- Form upload bukti dan tombol approve/reject manual dihapus dari frontend dan route.

Database:

- Migration baru `2026_11_29_000001_add_gateway_fields_to_subscription_payments.php`: menambah `gateway`, `gateway_order_id`, `gateway_reference`, `gateway_status`, `gateway_redirect_url`, `paid_at`; unique `gateway_order_id`/`gateway_reference`; index `(gateway, status)` dan `paid_at`; `proof_path` dibuat nullable dengan `down()` mengisi `''` sebelum restore `NOT NULL`.
- `migrate`/`rollback`/`migrate` ulang pada SQLite isolat: **VERIFY=OK** (6 kolom dan 4 index hilang saat rollback, kembali saat migrate).
- Migration diterapkan pada `padang_pos` setelah backup `padang_pos_backup_20261129_220539.json`; `verify_mysql_smoke.php` — **RESULT=OK**, tidak ada baris bisnis yang berubah.

Hasil test:

- `php artisan test tests/Feature/Subscription/SubscriptionBillingTest.php --colors=never` — **10 passed**: isolasi tenant, kasir 403, tenant suspended tetap boleh bayar, settlement aktif + replay idempoten, signature/nominal invalid, expire → rejected lalu bayar ulang, invoice sekali per periode, grandfathered tidak ditagih, rekonsiliasi command, approval ganda ditolak.
- `php artisan test --colors=never --compact` — **213 passed (1 skipped)**.
- Uji konkurensi MySQL: **1 passed (11 assertions)**. Awalnya gagal (`Failed asserting that 0 is identical to 1`) karena migration gateway masih **Pending** pada `padang_pos`, sehingga `UPDATE paid_at/gateway_status` gagal di kedua worker. Setelah migration diterapkan, test kembali PASS; lock `approvePayment()` tetap terbukti diperlukan oleh mutation check di §23.
- Pemeriksaan sisa fixture konkurensi: **0 baris**; `verify_mysql_smoke.php` — **RESULT=OK**.

Quality gate:

- `./vendor/bin/pint.bat` — PASS.
- `npx tsc --noEmit`, `npx eslint .`, `npm run format:check`, `npm run build` — bersih/sukses.
- `git diff --check` — bersih.

Keterbatasan yang tetap terbuka:

- Belum ada kredensial sandbox Midtrans pemilik, jadi tidak ada charge live; test memakai `Http::fake()` dan signature buatan.
- Webhook belum diuji dari Midtrans karena tidak ada URL publik; jalur rekonsiliasi yang diuji.
- Notifikasi email (`Invoice terbit` ke owner + admin tenant + Super Admin) sudah diputuskan tetapi belum diimplementasikan.
- Pemeriksaan desktop/mobile masih berupa review struktur dan build produksi, bukan perangkat fisik.

## 25. Verifikasi billing otomatis Xendit — Standard Automated Payment

Dijalankan pada 30 November 2026. Bagian ini menggantikan §24: provider aktif adalah Xendit, status invoice/subscription memakai kosakata baru, notifikasi email sudah diimplementasikan, dan alur unggah bukti/approve-reject manual tidak lagi tersedia. Automatic Recurring Payment masih ditunda sampai Standard stabil.

### Perubahan yang diuji

- Adapter `PaymentGateway` + `GatewayRegistry`: `XenditGateway` aktif, `MidtransGateway` tetap sebagai implementasi kedua.
- `SubscriptionBillingService` memakai status invoice `pending`/`awaiting_payment`/`paid`/`failed`/`expired`/`canceled`/`refunded` dan status subscription `trialing`/`active`/`past_due`/`expired`/`canceled`/`suspended`.
- `PaymentWebhookService` mencatat `payment_webhook_events`, memverifikasi `x-callback-token` dan `business_id`, mencocokkan referensi/nominal/currency, serta menangani replay dan event out-of-order.
- Command `subscriptions:reconcile-gateway --gateway=xendit` dan `subscriptions:process-lifecycle` (pengingat, grace 5 hari yang dapat diubah, suspend/pulihkan tenant).
- Email `SubscriptionBillingNotification`: invoice terbit, pengingat, sukses, gagal, dan langganan berakhir ke owner/admin tenant, email tenant, dan Super Admin.
- Halaman `/platform/billing-settings` mengubah `billing.grace_days` dengan validasi server-side dan audit platform.

### Hasil automated test

- `php artisan test --colors=never --compact` — **217 passed, 1 skipped (1448 assertions)**. Test Xendit mencakup isolasi tenant, kasir ditolak, tenant suspended boleh bayar, checkout nominal dari DB, webhook sukses + replay, token/nominal invalid, expired lalu bayar ulang, refund, invoice sekali per periode, grandfathered tidak ditagih, rekonsiliasi gateway, grace/suspend/pulih, email terkirim sekali, dan approval ganda ditolak.
- `php artisan test tests/Feature/Platform/PlatformBillingTest.php --filter='masa tenggang tagihan'` — **1 passed (19 assertions)**: owner ditolak, nilai `0` ditolak, `7` tersimpan, halaman menampilkan gateway `xendit`.
- `php artisan test tests/Unit/SubscriptionApprovalConcurrencyTest.php --colors=never` dengan `DB_CONNECTION=mysql`, `DB_DATABASE=padang_pos`, dan `POS_MYSQL_CONCURRENCY_TEST=true` — **1 passed (11 assertions)**: tepat satu worker berhasil, satu `ValidationException`, audit `subscription.payment_succeeded` tunggal.

### Database dan quality gate

- Backup sebelum migrasi: `C:/Users/LENOVO/AppData/Local/Temp/opencode/padang_pos_backup_20261130_041412.json`.
- `php artisan migrate --force --no-interaction` — tiga migrasi `2026_11_30_000001/000002/000003` **DONE**; tidak memakai `migrate:fresh`.
- `php C:/Users/LENOVO/AppData/Local/Temp/opencode/verify_mysql_smoke.php <backup>` — **RESULT=OK**: jumlah baris tabel lama sesuai backup, `tenant_id` bisnis terisi, tenant legacy tetap `active`, tabel langganan hadir, index/FK `payments` utuh. Dijalankan lagi setelah uji konkurensi dengan hasil **RESULT=OK**.
- `./vendor/bin/pint.bat --test` — **passed**.
- `npx tsc --noEmit`, `npx eslint .`, `npm run format:check`, `npm run build`, `git diff --check` — **bersih/sukses**.

### Keterbatasan yang tetap terbuka

- Tidak ada kredensial sandbox/live Xendit pemilik, sehingga tidak ada charge live; test memakai `Http::fake()` dan callback token buatan.
- Tidak ada URL webhook HTTPS publik, sehingga verifikasi webhook dari dashboard Xendit belum dapat dilakukan; jalur rekonsiliasi yang diuji.
- Tarif dan syarat aktivasi merchant Xendit belum diverifikasi dari sumber yang dapat diakses; jangan menyatakan biaya atau kelayakan pendaftaran final sebelum dikonfirmasi pemilik.
- Metode pembayaran tersimpan/tokenisasi dan recurring subscription provider belum diimplementasikan sampai Standard stabil; tidak ada auto-debit tanpa persetujuan eksplisit.
- Pemeriksaan desktop/mobile masih berupa review struktur, build, dan test Inertia, bukan perangkat fisik dengan browser nyata.
