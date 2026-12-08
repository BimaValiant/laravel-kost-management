# Sistem Manajemen Kost & Kontrakan

Fondasi aplikasi manajemen kost/kontrakan berbasis **Laravel 11**, **Laravel Breeze** (Blade + Alpine.js), **Tailwind CSS**, dan **MySQL**.

## Kebutuhan

- PHP ≥ 8.2 (ekstensi `pdo_mysql`, `mbstring`, `openssl`, `curl`, `zip`, `fileinfo`, `dom`, `xml`)
- Node.js ≥ 18 dan npm
- MySQL ≥ 8.0

> Catatan lingkungan saat ini: PHP bawaan XAMPP adalah 8.0 dan **tidak kompatibel** dengan Laravel 11. Gunakan PHP 8.2+ yang tersedia, misalnya `C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe`, untuk seluruh perintah Artisan/Composer.

## Instalasi

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Buat database MySQL:

```sql
CREATE DATABASE IF NOT EXISTS kost_kontrakan
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Sesuaikan `DB_*` di `.env` (default: `kost_kontrakan` / `root` / tanpa password), lalu:

```bash
php artisan migrate:fresh --seed
npm install
npm run build
php artisan serve
```

## Akun default (dari seeder)

| Role | Email | Password |
| --- | --- | --- |
| `admin` (Pemilik Kost) | `admin@kost.test` | `SEED_ADMIN_PASSWORD` (default lokal: `password`) |
| `tenant` (Penghuni) | `penghuni@kost.test` | `SEED_TENANT_PASSWORD` (default lokal: `password`) |

> Password `password` hanya untuk pengembangan lokal. Sebelum deploy, isi `SEED_ADMIN_PASSWORD` dan `SEED_TENANT_PASSWORD` di `.env` dengan password yang kuat.

Seeder juga membuat 1 properti ("Kost Melati") dan 5 kamar dengan status `occupied`, `available`, `booked`, `maintenance`, `available`.

## Autentikasi & role

- `users.role`: `admin`, `owner`, `staff`, atau `tenant` (default `tenant`).
- **Admin** memiliki akses penuh ke seluruh properti dan satu-satunya role yang dapat mengelola akun pengelola, sistem, dan audit log.
- **Owner** dapat membuka area admin tetapi **hanya melihat** data properti yang ditugaskan (read-only).
- **Staff** dapat mengelola operasional (kamar, kontrak, tagihan, pengeluaran, komplain, impor/ekspor) pada properti yang ditugaskan.
- Penugasan properti disimpan pada tabel pivot `property_user` dan diatur dari menu **Pengguna & akses**.
- Middleware `role` (alias `App\Http\Middleware\EnsureUserHasRole`), `property.access` (alias `EnsurePropertyAccess`), dan `two-factor` (alias `EnsureTwoFactorAuthenticated`) melindungi area admin.
- Setelah login, pengguna diarahkan ke `/admin/dashboard` atau `/tenant/dashboard` sesuai role; `/dashboard` juga melakukan redirect yang sama.
- Pendaftaran baru otomatis berrole `tenant`.
- Akun penghuni yang masih memiliki kontrak aktif atau riwayat kontrak tidak dapat dihapus (termasuk melalui profil sendiri) agar data kontrak dan tagihan tidak ikut terhapus.
- Administrasi wajib mengaktifkan **2FA TOTP** (Google Authenticator/Authy/dll.) sebelum dapat memakai area admin. Owner/staff dapat mengaktifkannya dari menu **Keamanan**. Kode pemulihan dibuat sekali dan dapat dibuat ulang dengan konfirmasi password.

## Halaman Publik

`/` menampilkan katalog kamar berstatus `available` (nama properti, tipe, harga, dan fasilitas). Tombol **Booking via WhatsApp** mengarah ke `https://wa.me/<nomor>?text=...`; nomor diambil dari pengaturan situs (fallback ke `WHATSAPP_BOOKING_NUMBER` di `.env`).

Halaman publik lain:

- `/kamar/{room}` — detail kamar: galeri foto, fasilitas, info properti, form pengajuan booking, dan kamar lain yang tersedia.
- `/properti/{property}` — detail properti beserta daftar kamar dan status ketersediaannya.
- `/halaman/{slug}` — halaman legal/informasi (mis. `kebijakan-privasi`, `syarat-ketentuan`, `tentang-kami`).

Konten **testimoni**, **kontak**, **sosial media**, dan **halaman legal** tidak di-hardcode. Semuanya dikelola dari database melalui menu admin dan nilai awalnya didefinisikan di `config/site.php`; jalankan `php artisan db:seed --class=SiteContentSeeder` untuk mengisi konten contoh.

Form **Ajukan Booking** di katalog membuat pengajuan `pending`, mengunci kamar menjadi `booked`, dan memberi kode booking unik (contoh `BK-AB12CD34EF`). Pengajuan dapat dicek atau dibatalkan calon penghuni melalui `/booking/status` menggunakan kode booking + email. Booking `pending` dan `approved` kedaluwarsa otomatis lewat scheduler:

- `BOOKING_PENDING_TTL_HOURS` (default `48` jam) untuk pengajuan yang belum ditinjau.
- `BOOKING_MOVE_IN_GRACE_DAYS` (default `3` hari setelah rencana masuk) untuk booking yang sudah disetujui tetapi belum menjadi kontrak.

Saat booking diajukan, disetujui, ditolak, dibatalkan, atau kedaluwarsa, aplikasi mengirim notifikasi in-app ke admin serta email dan WhatsApp konfirmasi ke calon penghuni. Pengiriman email mengikuti konfigurasi `MAIL_*`; WhatsApp menggunakan gateway Fonnte (`FONNTE_TOKEN`, `FONNTE_ENABLED`).

## Modul Admin

Seluruh halaman admin berada di prefix `/admin` dan dilindungi middleware `auth`, `verified`, `role:admin,owner,staff`, `property.access`, dan `two-factor`.

| Fitur | Halaman / rute |
| --- | --- |
| Dashboard | `/admin/dashboard` — ringkasan kamar terisi/kosong, pemasukan & pengeluaran bulan berjalan, laba bersih, dan daftar tagihan jatuh tempo/menunggak |
| Properti | `/admin/properties` — CRUD properti (tambah/hapus hanya admin) |
| Kamar | `/admin/properties/{property}/rooms` — CRUD kamar, harga sewa, fasilitas, dan status (tersedia cepat lewat dropdown) |
| Impor/ekspor kamar | `/admin/rooms/import`, `/admin/rooms/export`, `/admin/rooms/import-template` — CSV kompatibel Excel |
| Penghuni | `/admin/tenants` — daftar penghuni |
| Impor/ekspor penghuni | `/admin/tenants/import`, `/admin/tenants/export`, `/admin/tenants/import-template` — akun + kontrak aktif sekaligus |
| Kontrak | `/admin/contracts` — daftar, tambah, edit, akhiri kontrak, ubah harga sewa, dan lihat riwayat perubahan harga |
| Permintaan penghuni | `/admin/requests` — tinjau dan setujui/tolak permintaan perpanjangan sewa atau pindah kamar |
| Booking | `/admin/bookings` — tinjau pengajuan, setujui/tolak/batalkan, dan konversi booking menjadi kontrak |
| Tagihan | `/admin/invoices` — generate tagihan bulanan, catat pembayaran sebagian, batalkan/void, cek pembayaran Midtrans, unduh PDF, dan kirim email |
| Pengeluaran | `/admin/expenses` — CRUD pengeluaran per properti dengan unggah bukti/nota |
| Komplain | `/admin/complaints` — lihat laporan penghuni, ubah status (`pending` → `in_progress` → `resolved`), dan beri tanggapan |
| Laporan | `/admin/reports` — okupansi, pendapatan, piutang, pengeluaran, dan laba per properti + export CSV |
| Testimoni | `/admin/testimonials` — CRUD testimoni penghuni beserta foto, rating, status tampil, dan urutan (khusus admin) |
| Halaman | `/admin/pages` — CRUD halaman legal/informasi beserta slug, status terbit, dan tautan footer (khusus admin) |
| Pengaturan situs | `/admin/settings` — nama brand, tagline, kontak, dan sosial media yang tampil di halaman publik (khusus admin) |
| Pengguna & akses | `/admin/users` — buat owner/staff dan atur properti yang boleh diakses (khusus admin) |
| Keamanan | `/admin/two-factor/setup` — aktifkan 2FA, buat ulang kode pemulihan, nonaktifkan |
| Sistem | `/admin/system` — heartbeat scheduler & queue, job gagal, jadwal otomatis, dan backup database (khusus admin) |
| Audit | `/admin/audit-logs` — seluruh aktivitas CRUD, keamanan, impor/ekspor, dan sistem (khusus admin) |

Catatan perilaku:

- Mendaftarkan penghuni baru otomatis membuat akun `tenant`, menyimpan foto KTP ke `storage/app/public/ktp`, dan mengubah kamar terpilih menjadi `occupied`.
- "Generate Tagihan Bulan Ini" hanya membuat tagihan untuk kontrak `active` yang periode sewanya (`start_date` s.d. `end_date`) beririsan dengan bulan tagihan. Duplikasi dicegah berdasarkan kombinasi `contract_id` + `billing_month`.
- Tagihan bulan pertama memakai **prorata** bila tanggal mulai sewa bukan tanggal 1. `period_start`, `period_end`, `is_prorated`, dan `proration_days` disimpan pada invoice; kontrak dengan periode tidak valid dilewati.
- Biaya tambahan (listrik, air, sampah, denda) dapat ditambahkan sebelum tagihan dibayar; total dihitung ulang otomatis. Tagihan yang sudah lunas, dibatalkan, atau void tidak dapat diubah.
- Pembayaran sebagian dicatat pada tabel `payments` dan `invoices.amount_paid`. Status berubah menjadi `partial` sampai sisa tagihan lunas.
- Invoice dapat **dibatalkan** atau **di-void** dengan alasan; invoice yang sudah menerima pembayaran harus direfund terlebih dahulu.
- Invoice dan kwitansi dapat diunduh sebagai PDF tanpa dependency tambahan (`InvoicePdfService`) dan dikirim ke email penghuni (`InvoiceMail`).
- Harga sewa kontrak disimpan di `monthly_rent` (disinkronkan dengan `rent_amount` untuk kompatibilitas). Setiap perubahan harga dicatat di `contract_price_histories` beserta alasan dan tanggal efektif.
- Mengakhiri kontrak mengembalikan kamar ke status `available` (jika tidak ada kontrak aktif lain pada kamar tersebut).
- Saat **mengakhiri kontrak/checkout** (manual maupun otomatis oleh `contracts:expire`), tagihan bulan berjalan yang belum dibayar dipangkas sampai tanggal berakhir dan dihitung ulang secara prorata, sedangkan tagihan bulan-bulan berikutnya yang belum dibayar di-void. Tagihan yang sudah dibayar tidak diubah otomatis agar riwayat pembayaran tetap utuh; admin perlu memproses refund manual bila diperlukan.
- Menyetujui **permintaan pindah kamar** otomatis mengakhiri kontrak lama, membuat kontrak baru untuk kamar tujuan, dan memindahkan status kamar dalam satu transaksi. Tagihan bulan pindah pada kontrak lama dipangkas sampai H-1 dan dihitung ulang secara prorata; tagihan bulan-bulan berikutnya yang belum dibayar di-void agar tidak menagih ganda. Perpindahan ditolak jika tagihan pada bulan pindah atau setelahnya sudah menerima pembayaran — refund/void tagihan tersebut terlebih dahulu.
- Permintaan **perpanjangan sewa** hanya dapat disetujui selama kontrak asal masih aktif. Jika kontrak sudah diakhiri, permintaan tetap `pending` dan admin harus menolaknya atau membuat kontrak baru.
- Setiap penyesuaian/void tagihan otomatis karena checkout atau pindah kamar dikirim ke penghuni sebagai notifikasi aplikasi dan email berisi rincian tagihan yang berubah.
- Export CSV menggunakan UTF-8 BOM agar terbaca benar di Excel.
- Impor/ekspor memakai CSV (bisa dibuka/diedit di Excel atau LibreOffice). Setiap impor/ekspor dicatat di audit log. Impor kamar memperbarui baris dengan nomor kamar yang sama; impor penghuni membuat akun `tenant` dan kontrak aktif bila kamar tersedia.
- Bukti/nota pengeluaran menerima JPG, PNG, WEBP, atau PDF (maks. 4 MB).

Foto KTP, foto komplain, dan bukti pengeluaran disimpan di disk privat `storage/app/private` dan **tidak** diekspos lewat `/storage/...`. File hanya bisa dibuka melalui rute `/files/{ktp|complaints|expenses}/{filename}` oleh admin, owner/staff yang ditugaskan pada properti terkait, atau pemilik file (middleware `auth`, `verified`). `php artisan storage:link` tidak diperlukan untuk jenis upload ini.

Jalankan seluruh pengujian dengan:

```bash
php artisan test
```

## Portal Penghuni

Halaman di prefix `/tenant` (middleware `role:tenant`):

| Fitur | Halaman |
| --- | --- |
| Dashboard | `/tenant/dashboard` — info kamar yang ditempati, alamat properti, periode sewa, sisa masa sewa (hari), ringkasan tagihan, dan komplain aktif |
| Tagihan | `/tenant/invoices` — riwayat lengkap tagihan beserta rincian biaya dasar, biaya tambahan, status, sisa pembayaran, kwitansi, dan unduhan PDF |
| Komplain | `/tenant/complaints` — daftar laporan dengan status terkini + tanggapan admin |
| Lapor kerusakan | `/tenant/complaints/create` — form judul, deskripsi, dan upload foto (JPG/PNG, maks. 2 MB) |

Laporan akan otomatis melekat pada kamar dari kontrak `active` penghuni. Jika tidak ada kontrak aktif, pengiriman laporan ditolak. Foto disimpan di `storage/app/private/complaints` dan hanya bisa dibuka oleh admin atau pemilik laporan.

## Pembayaran Midtrans Snap (Sandbox)

Variabel `.env` yang diperlukan:

```dotenv
MIDTRANS_SERVER_KEY=SB-Mid-server-...
MIDTRANS_CLIENT_KEY=SB-Mid-client-...
MIDTRANS_IS_PRODUCTION=false
```

- Tombol **Bayar Sekarang** pada invoice `unpaid`/`partial`/`overdue` memanggil `MidtransService::createSnapTransaction()`, menyimpan `midtrans_order_id` + `midtrans_snap_token`, lalu menampilkan popup Snap (QRIS / Virtual Account) memakai `snap.js` sandbox. Untuk invoice yang sudah dibayar sebagian, Snap hanya menagih sisa tagihan.
- Webhook: `POST /midtrans/webhook` (tanpa auth/CSRF). Signature diverifikasi dengan `sha512(order_id + status_code + gross_amount + server_key)`.
- Status `settlement` atau `capture` (dengan `fraud_status=accept`) mencatat baris `payments`, mengisi `payment_type`, `transaction_id`, `settlement_time`, dan mengubah invoice menjadi `paid`/`partial`. Webhook bersifat idempoten: notifikasi duplikat tidak mengirim WA lagi.
- Refund/chargeback dicatat sebagai baris `payments` bertipe `refund`; refund penuh mengembalikan tagihan ke `unpaid`/`overdue`, sedangkan refund sebagian menyisakan status `partial`.
- Tombol **Cek pembayaran** (admin dan penghuni) memeriksa ulang status transaksi Midtrans secara langsung tanpa menunggu webhook.
- **Rekonsiliasi**: jika webhook gagal/terlewat, status transaksi dicek ulang langsung ke API Midtrans (`GET /v2/{order_id}/status`) lewat perintah:

  ```bash
  php artisan midtrans:check-status
  php artisan midtrans:check-status INV-20261201-ABC123
  php artisan midtrans:check-status --include-paid --days=30
  php artisan midtrans:check-status --dry-run
  ```

  Perintah ini memakai aturan transisi status yang sama dengan webhook. Tagihan `unpaid`/`overdue` yang ternyata sudah `settlement` akan otomatis menjadi `paid`; transaksi `expire`/`cancel`/`deny` membersihkan order lama agar bisa dibayar ulang. Opsi `--include-paid` ikut memeriksa refund/chargeback pada tagihan yang sudah lunas.
- Jadwal otomatis: `midtrans:check-status --days=30` setiap jam dan `midtrans:check-status --include-paid --days=30` setiap hari pukul 00:15.
- Set `MIDTRANS_IS_PRODUCTION=true` untuk memakai endpoint `app.midtrans.com` / `api.midtrans.com`. Setting ini dapat ditimpa via `MIDTRANS_SNAP_URL`, `MIDTRANS_SNAP_JS_URL`, dan `MIDTRANS_API_URL`.

Untuk sandbox, daftarkan URL webhook di Midtrans Dashboard → Settings → Configuration dengan `https://<domain-anda>/midtrans/webhook`.

## Notifikasi WhatsApp (Fonnte)

Variabel `.env`:

```dotenv
FONNTE_TOKEN=token-fonnte-anda
FONNTE_ENABLED=true
```

`WhatsAppService` memakai `Http::withHeaders(['Authorization' => token])->post(...)` ke `https://api.fonnte.com/send` (dapat diganti lewat `FONNTE_ENDPOINT`). Jika token kosong/disabled, service hanya mencatat log dan tidak memblokir alur aplikasi — aman untuk lokal.

Pesan dikirim otomatis saat:

1. Tagihan baru terbit (`InvoiceGenerator`, setelah transaksi DB committed).
2. Pengingat H-3 jatuh tempo lewat perintah:

   ```bash
   php artisan invoices:remind
   # opsi: --days=3 --month=2026-11
   ```

3. Pembayaran Midtrans lunas (dari webhook).

Nomor tujuan diambil dari `users.phone` (kolom baru saat mendaftarkan penghuni), dengan fallback ke `emergency_contact` pada kontrak. Nomor dinormalisasi ke format `62...`.

## Keamanan & push ke GitHub

- `.env`, seluruh `.env.*` kecuali `.env.example`, `database/*.sqlite`, dump `.sql`, log, dan file upload privat sudah masuk `.gitignore`. Jangan pernah memaksa commit file tersebut dengan `git add -f`.
- `.env.example` sengaja berisi kredensial kosong. Isi kredensial asli hanya di `.env` lokal/server.
- Sebelum deploy ke server publik: set `APP_DEBUG=false`, `APP_ENV=production`, generate `APP_KEY`, dan ganti password seeder lewat `SEED_ADMIN_PASSWORD` / `SEED_TENANT_PASSWORD`.
- Foto KTP dan komplain tidak bisa diakses langsung dari URL `/storage/...`, hanya lewat rute terotentikasi `/files/...`.
- `POST /midtrans/webhook` dilindungi rate limiter `midtrans-webhook` (maks. 60 request/menit per IP) selain verifikasi signature SHA-512.

## Persiapan Produksi (Email, Cron, Queue)

1. **Konfigurasi Email (`MustVerifyEmail` & Reset Password)**
   Akun pengguna mengimplementasikan `MustVerifyEmail` dan seluruh rute terotentikasi memakai middleware `verified`. Di server produksi, ubah `MAIL_MAILER=log` menjadi `smtp` dan isi kredensial SMTP (`MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`).

2. **Scheduler (Cron)**
   Tambahkan cron job berikut di server agar jadwal otomatis (`contracts:expire` harian pukul 00:01, `bookings:expire` tiap jam, `invoices:mark-overdue` harian pukul 00:05, `invoices:generate` tanggal 1 pukul 00:10, `invoices:remind` harian pukul 08:00, rekonsiliasi Midtrans tiap jam dan harian pukul 00:15, backup database harian pukul 02:00, serta heartbeat sistem tiap menit) berjalan:

   ```cron
   * * * * * cd /path/to/webkosan && php artisan schedule:run >> /dev/null 2>&1
   ```

   Untuk memeriksa daftar jadwal aktif, jalankan `php artisan schedule:list`. Status heartbeat scheduler, queue, dan backup terakhir dapat dilihat di `/admin/system`.

3. **Queue Worker**
   Karena `QUEUE_CONNECTION=database`, jalankan worker secara persisten (misalnya lewat Supervisor):

   ```bash
   php artisan queue:work --tries=3 --timeout=60
   ```

   Pengiriman WhatsApp (`App\Jobs\SendWhatsAppMessage`), email notifikasi tagihan/komplain/kontrak (`App\Notifications\AppNotification` mengimplementasikan `ShouldQueue` dan memakai channel `mail` + `database`), serta heartbeat queue (`App\Jobs\QueueHeartbeatJob`) dijalankan lewat queue. Tanpa worker, pesan hanya menumpuk di tabel `jobs` dan tidak pernah terkirim. Setelah deploy atau perubahan kode, jalankan `php artisan queue:restart` agar worker memuat kode terbaru. Job yang gagal setelah 3 percobaan dicatat di tabel `failed_jobs`, dapat diperiksa dengan `php artisan queue:failed`, dan dijalankan ulang dari `/admin/system`.

4. **Backup Database**
   Backup otomatis berjalan setiap hari pukul 02:00 dan dapat dijalankan manual dari `/admin/system` atau:

   ```bash
   php artisan system:backup
   ```

   Backup disimpan di `storage/app/private/backups` dan dipertahankan selama `BACKUP_KEEP_DAYS` hari (default 14). Driver SQLite menyalin file database; MySQL/MariaDB memakai `mysqldump`; PostgreSQL memakai `pg_dump`. Pastikan binary tersebut tersedia di server.

5. **2FA Administrator**
   Secara default administrator wajib mengaktifkan 2FA saat pertama kali membuka area admin. Set `TWO_FACTOR_ENFORCE_ADMIN=false` hanya bila kebijakan keamanan Anda mengizinkan admin tanpa 2FA.

## Struktur utama

| Bagian | Lokasi |
| --- | --- |
| Migration | `database/migrations/` |
| Seeder | `database/seeders/UserSeeder.php`, `PropertySeeder.php`, `SiteContentSeeder.php` |
| Model & relasi | `app/Models/` (`User`, `Property`, `Room`, `Contract`, `ContractPriceHistory`, `Invoice`, `Payment`, `Complaint`, `Expense`, `Testimonial`, `Page`, `SiteSetting`) |
| Middleware role | `app/Http/Middleware/EnsureUserHasRole.php` |
| Route | `routes/web.php` |
| Dashboard & portal | `resources/views/dashboards/`, `resources/views/tenant/` |
| Katalog publik | `app/Http/Controllers/HomeController.php`, `resources/views/home.blade.php` |
| Service | `app/Services/InvoiceGenerator.php`, `InvoicePdfService.php`, `MidtransService.php`, `MidtransPaymentProcessor.php`, `WhatsAppService.php` |
| Email tagihan | `app/Mail/InvoiceMail.php`, `resources/views/mail/invoice.blade.php` |
| Queue job | `app/Jobs/SendWhatsAppMessage.php` |
| Notifikasi in-app | `app/Notifications/AppNotification.php` |
| Webhook | `app/Http/Controllers/MidtransWebhookController.php` |
| Artisan command | `app/Console/Commands/InvoiceReminderCommand.php`, `CheckMidtransStatusCommand.php` |
| Konfigurasi gateway | `config/midtrans.php`, `config/whatsapp.php` |

## Status enum

- `rooms.status`: `available`, `occupied`, `booked`, `maintenance`
- `contracts.status`: `active`, `ended`
- `invoices.status`: `unpaid`, `partial`, `paid`, `overdue`, `cancelled`, `void`
- `payments.status`: `settlement`, `refund`
- `complaints.status`: `pending`, `in_progress`, `resolved`

`invoices.billing_month` disimpan sebagai tanggal dengan hari `01` untuk mewakili bulan tagihan. Tabel `payments` menyimpan ledger pembayaran/refund; `invoices.amount_paid` adalah hasil netto yang dihitung ulang dari ledger.

---

<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

You may also try the [Laravel Bootcamp](https://bootcamp.laravel.com), where you will be guided through building a modern Laravel application from scratch.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com/)**
- **[Tighten Co.](https://tighten.co)**
- **[WebReinvent](https://webreinvent.com/)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel/)**
- **[Cyber-Duck](https://cyber-duck.co.uk)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Jump24](https://jump24.co.uk)**
- **[Redberry](https://redberry.international/laravel/)**
- **[Active Logic](https://activelogic.com)**
- **[byte5](https://byte5.de)**
- **[OP.GG](https://op.gg)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
# laravel-kost-management
