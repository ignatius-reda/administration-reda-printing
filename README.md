# Reda Printing — Sistem Administrasi & Produksi

Aplikasi web internal untuk usaha percetakan **Reda Printing**: mencatat SPK (Surat Perintah Kerja), invoice, pembayaran customer, keuangan (kas, gaji, pinjaman), dan kalkulator penawaran cetak. Proyek ini adalah penulisan ulang dari versi awal berbasis Google Apps Script + Google Sheets ke aplikasi Laravel dengan database MySQL.

## Fitur

| Menu | Fungsi |
|---|---|
| **Ringkasan** (`/dashboard`) | KPI job berjalan/terlambat, grafik tren nilai invoice vs pengeluaran kas (harian/mingguan/bulanan), total piutang, dan antrean job yang perlu ditindaklanjuti. |
| **Daftar Job** (`/jobs`) | Filter job (berjalan, telat, belum lunas), ubah status produksi, catat pembayaran, kirim pengingat WhatsApp, cetak PDF SPK/Invoice. |
| **SPK** (`/spk`) | Buat/ubah SPK dengan penomoran otomatis `INV-RPE/xxx`, data customer otomatis tersimpan, rincian cetak multi-baris. |
| **Invoice** (`/invoices`) | Rincian tagihan untuk dua segmen: **Broker** (rumus lipat + rincian bahan/jasa) dan **Terima Jadi** (HPP internal + margin), DP, diskon, PPN. |
| **Keuangan** (`/finance`) | Saldo kas/rekening, uang masuk/keluar, gaji, pinjaman, transfer, upload bukti, ekspor CSV. Pembatalan tercatat sebagai revisi (audit trail), bukan dihapus. |
| **Kalkulator** (`/calculator`) | Penawaran lengkap dan ongkos cetak, daftar kertas, preset tarif, dan konversi penawaran menjadi SPK. |

## Tech Stack

### Backend
| Teknologi | Versi | Peran |
|---|---|---|
| **PHP** | ^8.2 | Bahasa server. |
| **Laravel** | ^12 | Framework utama: routing, Eloquent ORM, validasi, migrasi, queue-ready, testing. |
| **MySQL / MariaDB** | MariaDB 10.4 (XAMPP) | Database utama (`reda_printing`). Nominal rupiah disimpan sebagai `BIGINT` agar bebas error floating point. |
| **Inertia.js (server adapter)** | ^2.0 | Menghubungkan controller Laravel dengan halaman React tanpa membuat REST API terpisah. |
| **barryvdh/laravel-dompdf** | ^3.1 | Membuat PDF SPK dan Invoice dari template Blade. |
| **Ziggy** | ^2.4 | Helper `route()` Laravel di sisi JavaScript. |

### Frontend
| Teknologi | Versi | Peran |
|---|---|---|
| **React** | ^19 | Library UI. |
| **TypeScript** | ^5.7 | Pengetikan statis. |
| **Inertia.js (client)** | ^2.0 | Navigasi halaman ala SPA dengan data dari controller. |
| **Vite** | ^6 | Dev server dan bundler. |
| **Tailwind CSS** | ^4 | Styling berbasis utility + token CSS (`resources/css/tokens.css`). |
| **Recharts** | ^3 | Grafik area/line di Dashboard. |

### Design System: `design-core-v1`
UI memakai sistem desain pribadi berbahasa visual Apple HIG (light/dark, aksen Blue/Ink, permukaan berlapis, radius konsentris).

| Library | Peran |
|---|---|
| **@base-ui/react** | Primitif aksesibel (Dialog, Field), satu-satunya engine primitif. |
| **motion** | Animasi spring (`snappy`, `smooth`, `tactile`) untuk segmented control dan indikator menu aktif. |
| **@phosphor-icons/react** | Ikon (`regular` saat idle, `fill` saat aktif). |
| **sonner** | Toast notifikasi. |
| **Geist / Geist Mono** (`@fontsource-variable`) | Font cadangan setelah SF Pro. |

Komponen ada di `resources/js/components/design-core/`, shell aplikasi di `resources/js/layouts/bento-layout.tsx`.

### Testing & Tooling
- **PHPUnit** (feature + unit test, database SQLite `:memory:`).
- **ESLint + Prettier** untuk frontend.
- Script PowerShell untuk backup dan penjadwalan di folder `scripts/`.

## Struktur Penting

```
app/
  Console/Commands/ImportRedaSheetsCommand.php   # import data lama dari .xlsx
  Http/Controllers/                              # Dashboard, Order, Finance, Calculator
  Models/                                        # Order, Customer, Payment, FinanceEntry, Quote, ...
  Services/                                      # OrderCalculationService, FinanceService,
                                                 # QuoteCalculatorService, SheetsXlsxReader
database/migrations/                             # skema 16 tabel domain
resources/
  css/                                           # tokens.css + app.css
  js/components/design-core/                     # komponen design-core-v1
  js/layouts/bento-layout.tsx                    # shell sidebar
  js/pages/                                      # dashboard, jobs, spk, invoices, finance, calculator
  views/pdf/                                     # template PDF SPK & Invoice
scripts/                                         # backup & penjadwalan
tests/Feature/                                   # test alur utama
```

## Menjalankan di Lokal

Prasyarat: PHP 8.2+, Composer, Node.js 20+, MySQL/MariaDB (mis. XAMPP).

```powershell
git clone https://github.com/ignatius-reda/administration-reda-printing.git
cd administration-reda-printing

composer install
npm install

copy .env.example .env
php artisan key:generate
```

Atur koneksi database di `.env`:

```env
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=reda_printing
DB_USERNAME=reda_printing_app
DB_PASSWORD=isi_password_kuat
```

Buat database dan akun aplikasi dari konsol MySQL menggunakan akun pengelola. Gunakan password unik yang sama dengan `DB_PASSWORD`.

```sql
CREATE DATABASE IF NOT EXISTS reda_printing CHARACTER SET utf8mb4;
CREATE USER 'reda_printing_app'@'127.0.0.1' IDENTIFIED BY 'isi_password_kuat';
GRANT SELECT, INSERT, UPDATE, DELETE ON `reda\_printing`.* TO 'reda_printing_app'@'127.0.0.1';
```

Contoh `GRANT` memakai escape `_` agar cakupan skema sesuai nama persis. Jika MySQL memakai `partial_revokes=ON`, gunakan nama skema literal tanpa escape. Jalankan `php artisan migrate` dengan kredensial pengelola skema, lalu set `.env` kembali ke akun aplikasi. Jika perlu membuat admin pertama, isi `ADMIN_EMAIL` dan `ADMIN_PASSWORD` sebelum menjalankan seeder. Seeder mempertahankan password akun yang sudah ada.

```powershell
php artisan db:seed
npm run build          # atau: npm run dev
php artisan serve --host=127.0.0.1 --port=8000
```

Buka http://127.0.0.1:8000 dan masuk dengan akun admin.

## Login Google

Isi `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`, dan `GOOGLE_ALLOWED_EMAILS` di `.env` lokal. Samakan callback dengan **Authorized redirect URI** di Google Cloud. Pisahkan beberapa email admin dengan koma.

Untuk akun aplikasi yang sudah ada, masuk dengan password, lalu pilih **Tautkan akun Google** di Pengaturan Profil. Konfirmasi password dan pilih akun Google dengan email yang sama. Login berikutnya memakai identitas Google yang sudah tertaut. Email Gmail atau Google Workspace yang terverifikasi dan diizinkan dapat membuat akun admin saat login pertama. Simpan kredensial hanya di `.env` lokal.

## Cabut akses admin

Jalankan perintah ini dari terminal proyek setelah migrasi diterapkan. Ganti alamat contoh dengan email akun di aplikasi.

```powershell
php artisan admin:disable admin@example.com
```

Perintah memblokir login password dan Google, mencabut akses sesi serta **Ingat saya**, dan membatalkan tautan reset yang masih berlaku. Riwayat transaksi tetap tersimpan. Periksa alamat target sebelum menjalankan perintah agar akun admin darurat tetap bisa dipakai.

## Import Data Lama (Google Sheets)

Export spreadsheet **Reda Printing DB** sebagai `.xlsx`, lalu:

```powershell
php artisan reda:import-xlsx "C:\path\Reda Printing DB.xlsx" --dry-run   # cek jumlah baris
php artisan reda:import-xlsx "C:\path\Reda Printing DB.xlsx"             # import sungguhan
```

Impor XLSX hanya untuk migrasi awal: jalankan sekali pada database baru (data bawaan seeder boleh ada) sebelum aplikasi menerima pengguna. Impor ditolak jika sudah berhasil atau database berisi data operasional. `--dry-run` tetap dapat dipakai untuk melihat isi file tanpa menulis ke database. Arsip bukti lama disimpan di luar web root dan di luar `storage/app/public`. Untuk transaksi baru, unggah bukti melalui menu Keuangan agar aplikasi menyimpan dan menautkannya di disk privat.

## Backup

```powershell
.\scripts\backup-reda-printing.ps1 -BackupDir "D:\Backup-RedaPrinting" -KeepDays 30
.\scripts\register-backup-task.ps1 -Time "18:00" -BackupDir "D:\Backup-RedaPrinting"
```

Script membuat arsip ZIP berisi dump MySQL, `storage/app/public`, dan `storage/app/private/finance-evidence`, lalu menghapus arsip yang lebih tua dari `KeepDays`. Task Scheduler Windows menjalankannya setiap hari.

Isi `BACKUP_DB_USERNAME` dan `BACKUP_DB_PASSWORD` di `.env` bila akun backup berbeda dari akun aplikasi. Berikan akun backup hak yang dibutuhkan `mysqldump` untuk skema yang dicadangkan.

## Production

- Arahkan document root ke `public/`. Jalankan migrasi dengan akun pengelola skema dan gunakan akun database berhak CRUD untuk proses aplikasi.
- Set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://domain-anda`, dan `SESSION_SECURE_COOKIE=true`. Pertahankan `HttpOnly` dan `SameSite=Lax`. Aktifkan redirect HTTP ke HTTPS pada hosting, lalu HSTS setelah HTTPS terverifikasi.
- Set mailer production untuk reset password dan simpan log serta backup di luar web root dengan akses terbatas. Uji satu pemulihan di database terpisah sebelum go-live.
- Jika OAuth diaktifkan, set `GOOGLE_REDIRECT_URI` ke callback HTTPS dari domain production dan daftarkan URL yang sama di Google Cloud. Setelah perubahan konfigurasi, jalankan `php artisan config:cache`. Periksa redirect HTTPS, header, cookie sesi, halaman error, dan pengiriman email reset pada hosting.

## Testing

```powershell
php artisan test
npm run build
```

## Catatan Teknis

- **DomPDF tanpa `ext-gd`:** logo di template PDF memakai JPEG (`public/images/reda-logo.jpg`), karena PNG ber-alpha butuh ekstensi GD.
- **Query tanggal:** gunakan `whereDate(...)` agar konsisten di MySQL dan SQLite (test).
- **Excel:** angka besar di `.xlsx` bisa berbentuk notasi ilmiah (`1.47E+7`); parser sudah menanganinya.
