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
DB_USERNAME=root
DB_PASSWORD=
```

Buat database `reda_printing` di MySQL, lalu:

```powershell
php artisan migrate --seed
php artisan storage:link
npm run build          # atau: npm run dev
php artisan serve --host=127.0.0.1 --port=8000
```

Buka http://127.0.0.1:8000. Akun bawaan seeder: `admin@redaprinting.local` / `password`.

> **Penting:** ganti password akun bawaan sebelum aplikasi dipakai operasional atau dibuka ke internet.

## Import Data Lama (Google Sheets)

Export spreadsheet **Reda Printing DB** sebagai `.xlsx`, lalu:

```powershell
php artisan reda:import-xlsx "C:\path\Reda Printing DB.xlsx" --dry-run   # cek jumlah baris
php artisan reda:import-xlsx "C:\path\Reda Printing DB.xlsx"             # import sungguhan
```

Import berjalan dalam satu transaksi dan idempoten (aman dijalankan ulang). File bukti pengeluaran disalin manual ke `storage/app/public/finance-evidence/`.

## Backup

```powershell
.\scripts\backup-reda-printing.ps1 -BackupDir "D:\Backup-RedaPrinting" -KeepDays 30
.\scripts\register-backup-task.ps1 -Time "18:00" -BackupDir "D:\Backup-RedaPrinting"
```

Script membuat arsip ZIP berisi dump MySQL dan folder `storage/app/public`, lalu menghapus arsip yang lebih tua dari `KeepDays`. Task Scheduler Windows menjalankannya setiap hari.

## Testing

```powershell
php artisan test
npm run build
```

## Catatan Teknis

- **DomPDF tanpa `ext-gd`:** logo di template PDF memakai JPEG (`public/images/reda-logo.jpg`), karena PNG ber-alpha butuh ekstensi GD.
- **Query tanggal:** gunakan `whereDate(...)` agar konsisten di MySQL dan SQLite (test).
- **Excel:** angka besar di `.xlsx` bisa berbentuk notasi ilmiah (`1.47E+7`); parser sudah menanganinya.
