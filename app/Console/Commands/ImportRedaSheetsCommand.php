<?php

namespace App\Console\Commands;

use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\FinanceAccount;
use App\Models\FinanceEntry;
use App\Models\InvoiceItem;
use App\Models\JobDetail;
use App\Models\Loan;
use App\Models\OptionList;
use App\Models\Order;
use App\Models\Paper;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\RatePreset;
use App\Services\SheetsXlsxReader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

class ImportRedaSheetsCommand extends Command
{
    private const IMPORT_MARKER = 'legacy_xlsx_imported';

    protected $signature = 'reda:import-xlsx
        {path : Path ke file .xlsx hasil export dari Google Sheets Reda Printing DB}
        {--dry-run : Hanya tampilkan ringkasan baris tanpa menulis ke database}';

    protected $description = 'Migrasi awal data historis dari export XLSX Google Sheets Reda Printing DB';

    public function handle(SheetsXlsxReader $reader): int
    {
        $path = (string) $this->argument('path');
        $dryRun = (bool) $this->option('dry-run');

        try {
            $sheets = $reader->read($path);
            $rawSheets = $reader->readRaw($path);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Membaca workbook: '.$path);
        $this->line('Tab terdeteksi: '.implode(', ', array_keys($sheets)));

        $summary = [
            'Info_Usaha' => count($sheets['Info_Usaha'] ?? []),
            'Pengaturan' => max(0, count($rawSheets['Pengaturan'] ?? []) - 1),
            'Customers' => count($sheets['Customers'] ?? []),
            'Orders' => count($sheets['Orders'] ?? []),
            'Job_Details' => count($sheets['Job_Details'] ?? []),
            'Invoice_Items' => count($sheets['Invoice_Items'] ?? []),
            'Pembayaran' => count($sheets['Pembayaran'] ?? []),
            'Kas_Rekening' => count($this->extractLatestLedger($sheets['Kas_Rekening'] ?? [])),
            'Karyawan' => count($this->extractLatestLedger($sheets['Karyawan'] ?? [])),
            'Pinjaman' => count($this->extractLatestLedger($sheets['Pinjaman'] ?? [])),
            'Buku_Kas' => count($this->extractLatestLedger($sheets['Buku_Kas'] ?? [])),
            'DaftarKertas' => count($sheets['DaftarKertas'] ?? []),
            'PresetTarif' => count($sheets['PresetTarif'] ?? []),
            'Penawaran' => count($sheets['Penawaran'] ?? []),
        ];

        $this->table(
            ['Tab Sumber', 'Jumlah Baris'],
            collect($summary)->map(fn ($v, $k) => [$k, $v])->values()->all()
        );

        if ($dryRun) {
            $this->warn('Mode --dry-run aktif: tidak ada data yang ditulis ke database.');

            return self::SUCCESS;
        }

        $counts = DB::transaction(function () use ($sheets, $rawSheets) {
            $started = BusinessSetting::query()->insertOrIgnore([
                'key' => self::IMPORT_MARKER,
                'value' => now()->toIso8601String(),
            ]);
            if ($started === 0) {
                return null;
            }

            if ($this->hasOperationalData()) {
                BusinessSetting::query()->where('key', self::IMPORT_MARKER)->delete();

                return null;
            }

            $counts = [];

            $counts['business_settings'] = $this->importBusinessSettings($sheets['Info_Usaha'] ?? []);
            $counts['option_lists'] = $this->importOptionLists($rawSheets['Pengaturan'] ?? []);
            $customerMap = $this->importCustomers($sheets['Customers'] ?? []);
            $counts['customers'] = count($customerMap);

            $orderMap = $this->importOrders($sheets['Orders'] ?? [], $customerMap);
            $counts['orders'] = count($orderMap);

            $counts['job_details'] = $this->importJobDetails($sheets['Job_Details'] ?? [], $orderMap);
            $counts['invoice_items'] = $this->importInvoiceItems($sheets['Invoice_Items'] ?? [], $orderMap);

            $accountMap = $this->importAccounts($this->extractLatestLedger($sheets['Kas_Rekening'] ?? []));
            $counts['finance_accounts'] = count($accountMap);

            $employeeMap = $this->importEmployees($this->extractLatestLedger($sheets['Karyawan'] ?? []));
            $counts['employees'] = count($employeeMap);

            $loanMap = $this->importLoans($this->extractLatestLedger($sheets['Pinjaman'] ?? []));
            $counts['loans'] = count($loanMap);

            $counts['payments'] = $this->importPayments(
                $sheets['Pembayaran'] ?? [],
                $this->extractLatestLedger($sheets['Koreksi_Pembayaran'] ?? []),
                $this->extractLatestLedger($sheets['Rekening_Pembayaran'] ?? []),
                $orderMap,
                $accountMap
            );

            $counts['finance_entries'] = $this->importFinanceEntries(
                $this->extractLatestLedger($sheets['Buku_Kas'] ?? []),
                $accountMap,
                $orderMap,
                $employeeMap,
                $loanMap
            );

            $counts['papers'] = $this->importPapers($sheets['DaftarKertas'] ?? []);
            $counts['rate_presets'] = $this->importRatePresets($sheets['PresetTarif'] ?? []);
            $counts['quotes'] = $this->importQuotes($sheets['Penawaran'] ?? []);

            return $counts;
        });

        if ($counts === null) {
            $this->error('Impor ditolak: migrasi hanya boleh dijalankan sekali pada database baru, sebelum ada data operasional.');

            return self::FAILURE;
        }

        $this->info('Import selesai dengan transaksi aman:');
        $this->table(
            ['Tabel MySQL', 'Diproses'],
            collect($counts)->map(fn ($v, $k) => [$k, $v])->values()->all()
        );

        return self::SUCCESS;
    }

    private function hasOperationalData(): bool
    {
        foreach ([Customer::class, Order::class, FinanceEntry::class, Employee::class, Loan::class, Paper::class, RatePreset::class, Quote::class] as $model) {
            if ($model::query()->exists()) {
                return true;
            }
        }

        return FinanceAccount::query()
            ->whereNotIn('code', ['KAS-TUNAI', 'BANK-OPERASIONAL'])
            ->orWhereNotNull('opening_balance')
            ->orWhereNull('last_reason')
            ->orWhere('last_reason', '!=', 'Akun awal')
            ->exists();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function importBusinessSettings(array $rows): int
    {
        $n = 0;
        foreach ($rows as $r) {
            $key = trim((string) ($r['Key'] ?? ''));
            if ($key === '' || strcasecmp($key, self::IMPORT_MARKER) === 0) {
                continue;
            }
            BusinessSetting::updateOrCreate(
                ['key' => $key],
                ['value' => (string) ($r['Value'] ?? '')]
            );
            $n++;
        }

        return $n;
    }

    /**
     * @param  list<list<mixed>>  $rawRows
     */
    private function importOptionLists(array $rawRows): int
    {
        if (count($rawRows) < 2) {
            return 0;
        }

        $headers = array_map(fn ($h) => trim((string) $h), $rawRows[0]);
        $n = 0;

        foreach ($headers as $colIdx => $category) {
            if ($category === '') {
                continue;
            }
            $sort = 1;
            for ($i = 1; $i < count($rawRows); $i++) {
                $label = trim((string) ($rawRows[$i][$colIdx] ?? ''));
                if ($label === '') {
                    continue;
                }
                OptionList::updateOrCreate(
                    ['category' => $category, 'label' => $label],
                    ['sort_order' => $sort++, 'is_active' => true]
                );
                $n++;
            }
        }

        return $n;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, int>
     */
    private function importCustomers(array $rows): array
    {
        $map = [];
        $seq = 1;
        foreach ($rows as $r) {
            $name = trim((string) ($r['Nama'] ?? ''));
            if ($name === '') {
                continue;
            }
            $code = trim((string) ($r['ID_Customer'] ?? ''));
            if ($code === '') {
                $code = sprintf('CUST-%04d', $seq++);
            }

            $customer = Customer::updateOrCreate(
                ['customer_code' => $code],
                [
                    'name' => $name,
                    'phone' => trim((string) ($r['Kontak'] ?? '')) ?: null,
                    'address' => trim((string) ($r['Alamat'] ?? '')) ?: null,
                    'npwp' => trim((string) ($r['NPWP'] ?? '')) ?: null,
                    'notes' => trim((string) ($r['Catatan'] ?? '')) ?: null,
                ]
            );
            $map[$code] = $customer->id;
            $map[strtolower($name)] = $customer->id;
        }

        return $map;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, int>  $customerMap
     * @return array<string, int>
     */
    private function importOrders(array $rows, array $customerMap): array
    {
        $map = [];
        foreach ($rows as $r) {
            $jobNo = trim((string) ($r['No_Job'] ?? ''));
            if ($jobNo === '') {
                continue;
            }

            $custCode = trim((string) ($r['ID_Customer'] ?? ''));
            $custName = trim((string) ($r['Nama_Customer'] ?? 'Tanpa Nama'));
            $customerId = $customerMap[$custCode] ?? $customerMap[strtolower($custName)] ?? null;

            $materialCost = SheetsXlsxReader::parseInt($r['Biaya_Bahan'] ?? 0);
            $otherCost = SheetsXlsxReader::parseInt($r['Biaya_Lain'] ?? 0);
            $segment = ($materialCost > 0 || $otherCost > 0) ? 'real' : 'broker';

            $total = SheetsXlsxReader::parseInt($r['Total'] ?? 0);
            $paid = SheetsXlsxReader::parseInt($r['Dibayar'] ?? 0);
            $remaining = isset($r['Sisa']) && $r['Sisa'] !== ''
                ? SheetsXlsxReader::parseInt($r['Sisa'])
                : max(0, $total - $paid);

            $order = Order::updateOrCreate(
                ['job_no' => $jobNo],
                [
                    'customer_id' => $customerId,
                    'customer_name' => $custName,
                    'customer_phone' => trim((string) ($r['Kontak'] ?? '')) ?: null,
                    'segment' => $segment,
                    'title' => trim((string) ($r['Judul'] ?? $jobNo)),
                    'order_type' => trim((string) ($r['Jenis'] ?? 'Lainnya')) ?: 'Lainnya',
                    'received_by' => trim((string) ($r['Diterima_Oleh'] ?? '')) ?: null,
                    'entry_date' => SheetsXlsxReader::parseDate($r['Tanggal_Masuk'] ?? null) ?? now()->toDateString(),
                    'deadline' => SheetsXlsxReader::parseDate($r['Deadline'] ?? null),
                    'priority' => trim((string) ($r['Prioritas'] ?? 'Biasa')) ?: 'Biasa',
                    'production_status' => trim((string) ($r['Status_Produksi'] ?? 'Baru')) ?: 'Baru',
                    'subtotal' => SheetsXlsxReader::parseInt($r['Subtotal'] ?? 0),
                    'extra_cost' => SheetsXlsxReader::parseInt($r['Biaya_Tambahan'] ?? 0),
                    'discount' => SheetsXlsxReader::parseInt($r['Diskon'] ?? 0),
                    'ppn_percent' => SheetsXlsxReader::parseFloat($r['PPN_Persen'] ?? 0),
                    'total' => $total,
                    'paid' => $paid,
                    'remaining' => $remaining,
                    'material_cost' => $materialCost,
                    'other_cost' => $otherCost,
                    'margin' => SheetsXlsxReader::parseInt($r['Margin'] ?? 0),
                    'invoice_date' => SheetsXlsxReader::parseDate($r['Tgl_Invoice'] ?? null),
                    'due_date' => SheetsXlsxReader::parseDate($r['Jatuh_Tempo'] ?? null),
                    'print_completed_date' => SheetsXlsxReader::parseDate($r['Tgl_Selesai_Cetak'] ?? null),
                    'quantity_count' => ($r['Jumlah_Buku'] ?? '') !== '' ? max(0, SheetsXlsxReader::parseInt($r['Jumlah_Buku'])) : null,
                    'quantity_unit' => trim((string) ($r['Satuan_Jumlah'] ?? 'buku')) ?: 'buku',
                    'notes' => trim((string) ($r['Keterangan'] ?? '')) ?: null,
                ]
            );

            $map[$jobNo] = $order->id;
        }

        return $map;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, int>  $orderMap
     */
    private function importJobDetails(array $rows, array $orderMap): int
    {
        $byOrder = [];
        foreach ($rows as $r) {
            $jobNo = trim((string) ($r['No_Job'] ?? ''));
            if (! isset($orderMap[$jobNo])) {
                continue;
            }
            $byOrder[$orderMap[$jobNo]][] = $r;
        }

        $n = 0;
        foreach ($byOrder as $orderId => $details) {
            JobDetail::where('order_id', $orderId)->delete();
            foreach ($details as $idx => $r) {
                JobDetail::create([
                    'order_id' => $orderId,
                    'line_no' => max(1, SheetsXlsxReader::parseInt($r['No'] ?? ($idx + 1))),
                    'print_type' => trim((string) ($r['Jenis_Cetakan'] ?? 'Buku')) ?: 'Buku',
                    'title' => trim((string) ($r['Judul'] ?? '')) ?: null,
                    'paper_size' => trim((string) ($r['Ukuran_Kertas'] ?? '')) ?: null,
                    'paper_type' => trim((string) ($r['Kertas'] ?? '')) ?: null,
                    'quantity' => ($r['Jumlah'] ?? '') !== '' ? SheetsXlsxReader::parseFloat($r['Jumlah']) : null,
                    'color' => trim((string) ($r['Warna'] ?? '')) ?: null,
                    'banner_material' => trim((string) ($r['Bahan'] ?? '')) ?: null,
                    'length_m' => ($r['Panjang_m'] ?? '') !== '' ? SheetsXlsxReader::parseFloat($r['Panjang_m']) : null,
                    'width_m' => ($r['Lebar_m'] ?? '') !== '' ? SheetsXlsxReader::parseFloat($r['Lebar_m']) : null,
                    'finishing' => trim((string) ($r['Finishing'] ?? '')) ?: null,
                    'machine' => trim((string) ($r['Mesin_Rincian'] ?? '')) ?: null,
                    'druk' => trim((string) ($r['Druk_Rincian'] ?? '')) ?: null,
                    'notes' => trim((string) ($r['Catatan_Rincian'] ?? '')) ?: null,
                ]);
                $n++;
            }
        }

        return $n;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, int>  $orderMap
     */
    private function importInvoiceItems(array $rows, array $orderMap): int
    {
        $byOrder = [];
        foreach ($rows as $r) {
            $jobNo = trim((string) ($r['No_Job'] ?? ''));
            if (! isset($orderMap[$jobNo])) {
                continue;
            }
            $byOrder[$orderMap[$jobNo]][] = $r;
        }

        $n = 0;
        foreach ($byOrder as $orderId => $items) {
            InvoiceItem::where('order_id', $orderId)->delete();
            foreach ($items as $idx => $r) {
                $rawMode = strtolower(trim((string) ($r['Mode_Hitung'] ?? 'unit')));
                $calcMode = in_array($rawMode, ['unit', 'sum', 'fixed', 'direct'], true) ? $rawMode : 'unit';

                $comp = null;
                if (! empty($r['Komponen_JSON'])) {
                    $decoded = json_decode((string) $r['Komponen_JSON'], true);
                    if (is_array($decoded)) {
                        $comp = $decoded;
                    }
                }

                InvoiceItem::create([
                    'order_id' => $orderId,
                    'line_no' => max(1, SheetsXlsxReader::parseInt($r['No'] ?? ($idx + 1))),
                    'item_type' => trim((string) ($r['Tipe'] ?? 'Cetak')) ?: 'Cetak',
                    'description' => trim((string) ($r['Deskripsi'] ?? '-')) ?: '-',
                    'qty' => SheetsXlsxReader::parseFloat($r['Qty'] ?? 1),
                    'unit' => trim((string) ($r['Satuan'] ?? '')) ?: null,
                    'unit_price' => SheetsXlsxReader::parseFloat($r['Harga'] ?? 0),
                    'subtotal' => SheetsXlsxReader::parseInt($r['Subtotal'] ?? 0),
                    'folds' => ($r['Lipatan'] ?? '') !== '' ? max(0, SheetsXlsxReader::parseInt($r['Lipatan'])) : null,
                    'calc_mode' => $calcMode,
                    'components_json' => $comp,
                    'fixed_cost' => SheetsXlsxReader::parseInt($r['Biaya_Fix'] ?? 0),
                    'formula_text' => trim((string) ($r['Rumus'] ?? '')) ?: null,
                ]);
                $n++;
            }
        }

        return $n;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, array<string, mixed>>
     */
    private function extractLatestLedger(array $rows): array
    {
        $latest = [];
        foreach ($rows as $r) {
            $jsonStr = $r['JSON'] ?? $r['Data'] ?? (array_values($r)[3] ?? '');
            if (! is_string($jsonStr) || trim($jsonStr) === '') {
                continue;
            }
            $data = json_decode($jsonStr, true);
            if (! is_array($data) || empty($data['id'])) {
                continue;
            }
            $id = (string) $data['id'];
            $rev = (int) ($data['rev'] ?? 1);
            if (! isset($latest[$id]) || $rev >= (int) ($latest[$id]['rev'] ?? 0)) {
                $latest[$id] = $data;
            }
        }

        return $latest;
    }

    /**
     * @param  array<string, array<string, mixed>>  $records
     * @return array<string, int>
     */
    private function importAccounts(array $records): array
    {
        $map = [];
        foreach ($records as $id => $rec) {
            $acc = FinanceAccount::updateOrCreate(
                ['code' => $id],
                [
                    'name' => (string) ($rec['name'] ?? $id),
                    'opening_balance' => array_key_exists('opening', $rec) && $rec['opening'] !== null ? (int) round((float) $rec['opening']) : null,
                    'is_active' => (bool) ($rec['active'] ?? true),
                    'revision' => max(1, (int) ($rec['rev'] ?? 1)),
                    'last_reason' => (string) ($rec['reason'] ?? 'Import Sheets'),
                ]
            );
            $map[$id] = $acc->id;
        }

        // Pastikan map juga memuat akun existing di DB (misal KAS-TUNAI / BANK-OPERASIONAL dari seeder)
        foreach (FinanceAccount::all() as $existing) {
            $map[$existing->code] = $existing->id;
        }

        return $map;
    }

    /**
     * @param  array<string, array<string, mixed>>  $records
     * @return array<string, int>
     */
    private function importEmployees(array $records): array
    {
        $map = [];
        foreach ($records as $id => $rec) {
            $name = trim((string) ($rec['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $emp = Employee::updateOrCreate(
                ['name' => $name],
                [
                    'position' => trim((string) ($rec['role'] ?? $rec['position'] ?? '')) ?: null,
                    'base_salary' => (int) round((float) ($rec['salary'] ?? $rec['base_salary'] ?? 0)),
                    'is_active' => (bool) ($rec['active'] ?? true),
                    'revision' => max(1, (int) ($rec['rev'] ?? 1)),
                    'last_reason' => (string) ($rec['reason'] ?? 'Import Sheets'),
                ]
            );
            $map[$id] = $emp->id;
        }

        return $map;
    }

    /**
     * @param  array<string, array<string, mixed>>  $records
     * @return array<string, int>
     */
    private function importLoans(array $records): array
    {
        $map = [];
        foreach ($records as $id => $rec) {
            $name = trim((string) ($rec['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $loan = Loan::updateOrCreate(
                ['name' => $name, 'lender' => trim((string) ($rec['lender'] ?? '-')) ?: '-'],
                [
                    'opening_balance' => (int) round((float) ($rec['opening'] ?? $rec['principal'] ?? 0)),
                    'installment' => (int) round((float) ($rec['installment'] ?? 0)),
                    'next_due_date' => SheetsXlsxReader::parseDate($rec['due'] ?? $rec['nextDue'] ?? null),
                    'notes' => trim((string) ($rec['note'] ?? '')) ?: null,
                    'is_active' => (bool) ($rec['active'] ?? true),
                    'revision' => max(1, (int) ($rec['rev'] ?? 1)),
                    'last_reason' => (string) ($rec['reason'] ?? 'Import Sheets'),
                ]
            );
            $map[$id] = $loan->id;
        }

        return $map;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, array<string, mixed>>  $corrections
     * @param  array<string, array<string, mixed>>  $accountBindings
     * @param  array<string, int>  $orderMap
     * @param  array<string, int>  $accountMap
     */
    private function importPayments(
        array $rows,
        array $corrections,
        array $accountBindings,
        array $orderMap,
        array $accountMap
    ): int {
        $n = 0;
        foreach ($rows as $idx => $r) {
            $jobNo = trim((string) ($r['No_Job'] ?? ''));
            if (! isset($orderMap[$jobNo])) {
                continue;
            }

            $rawId = trim((string) ($r['ID_Pembayaran'] ?? ''));
            $uuid = Str::isUuid($rawId)
                ? $rawId
                : Uuid::uuid5(Uuid::NAMESPACE_OID, $jobNo.'|'.($rawId ?: $idx).'|'.($r['Tanggal'] ?? '').'|'.($r['Jumlah'] ?? ''))->toString();

            $corr = $rawId !== '' ? ($corrections[$rawId] ?? null) : null;
            $binding = $rawId !== '' ? ($accountBindings[$rawId] ?? null) : null;

            $accCode = (string) ($binding['accountId'] ?? $corr['accountId'] ?? $r['Rekening'] ?? '');
            $accountId = $accountMap[$accCode] ?? null;

            $isActive = $corr ? (bool) ($corr['active'] ?? true) : true;
            $amount = $corr && isset($corr['amount'])
                ? (int) round((float) $corr['amount'])
                : SheetsXlsxReader::parseInt($r['Jumlah'] ?? 0);

            $reqId = trim((string) ($r['Request_ID'] ?? '')) ?: null;

            Payment::updateOrCreate(
                ['payment_uuid' => $uuid],
                [
                    'order_id' => $orderMap[$jobNo],
                    'account_id' => $accountId,
                    'payment_date' => SheetsXlsxReader::parseDate($corr['date'] ?? $r['Tanggal'] ?? null) ?? now()->toDateString(),
                    'amount' => $amount,
                    'method' => trim((string) ($corr['method'] ?? $r['Metode'] ?? 'Pembayaran')) ?: 'Pembayaran',
                    'notes' => trim((string) ($corr['note'] ?? $r['Catatan'] ?? '')) ?: null,
                    'request_id' => $reqId,
                    'revision' => max(1, (int) ($corr['rev'] ?? 1)),
                    'is_active' => $isActive,
                    'last_reason' => $corr['reason'] ?? 'Import Sheets',
                ]
            );
            $n++;
        }

        return $n;
    }

    /**
     * @param  array<string, array<string, mixed>>  $records
     * @param  array<string, int>  $accountMap
     * @param  array<string, int>  $orderMap
     * @param  array<string, int>  $employeeMap
     * @param  array<string, int>  $loanMap
     */
    private function importFinanceEntries(
        array $records,
        array $accountMap,
        array $orderMap,
        array $employeeMap,
        array $loanMap
    ): int {
        $validKinds = ['EXPENSE', 'STOCK', 'ASSET', 'SALARY', 'BONUS', 'LOAN_DRAW', 'LOAN_PAY', 'TRANSFER', 'ADJUST', 'OWNER', 'OTHER_IN'];
        $defaultAccountId = reset($accountMap) ?: null;
        if (! $defaultAccountId) {
            return 0;
        }

        $n = 0;
        foreach ($records as $id => $rec) {
            $kind = strtoupper((string) ($rec['kind'] ?? 'EXPENSE'));
            if (! in_array($kind, $validKinds, true)) {
                $kind = 'EXPENSE';
            }

            $uuid = Str::isUuid($id)
                ? $id
                : Uuid::uuid5(Uuid::NAMESPACE_OID, 'entry|'.$id)->toString();

            $accId = $accountMap[(string) ($rec['accountId'] ?? '')] ?? $defaultAccountId;
            $targetAccId = ! empty($rec['toAccountId']) ? ($accountMap[(string) $rec['toAccountId']] ?? null) : null;
            $orderId = ! empty($rec['orderNo']) ? ($orderMap[(string) $rec['orderNo']] ?? null) : null;
            $empId = ! empty($rec['employeeId']) ? ($employeeMap[(string) $rec['employeeId']] ?? null) : null;
            $loanId = ! empty($rec['loanId']) ? ($loanMap[(string) $rec['loanId']] ?? null) : null;

            FinanceEntry::updateOrCreate(
                ['entry_uuid' => $uuid],
                [
                    'kind' => $kind,
                    'entry_date' => SheetsXlsxReader::parseDate($rec['date'] ?? null) ?? now()->toDateString(),
                    'account_id' => $accId,
                    'target_account_id' => $targetAccId,
                    'order_id' => $orderId,
                    'employee_id' => $empId,
                    'loan_id' => $loanId,
                    'description' => trim((string) ($rec['desc'] ?? $rec['description'] ?? $kind)) ?: $kind,
                    'category' => trim((string) ($rec['category'] ?? '')) ?: null,
                    'supplier' => trim((string) ($rec['supplier'] ?? '')) ?: null,
                    'amount' => (int) round((float) ($rec['amount'] ?? 0)),
                    'principal' => (int) round((float) ($rec['principal'] ?? 0)),
                    'interest' => (int) round((float) ($rec['interest'] ?? 0)),
                    'fee' => (int) round((float) ($rec['fee'] ?? 0)),
                    'salary_base' => (int) round((float) ($rec['base'] ?? 0)),
                    'salary_extra' => (int) round((float) ($rec['extra'] ?? 0)),
                    'salary_deduction' => (int) round((float) ($rec['deduction'] ?? 0)),
                    'period_from' => SheetsXlsxReader::parseDate($rec['periodFrom'] ?? null),
                    'period_to' => SheetsXlsxReader::parseDate($rec['periodTo'] ?? null),
                    'next_due_date' => SheetsXlsxReader::parseDate($rec['nextDue'] ?? null),
                    'adjust_actual' => isset($rec['actual']) ? (int) round((float) $rec['actual']) : null,
                    'adjust_before' => isset($rec['before']) ? (int) round((float) $rec['before']) : null,
                    'adjust_delta' => isset($rec['delta']) ? (int) round((float) $rec['delta']) : null,
                    'items_json' => is_array($rec['items'] ?? null) ? $rec['items'] : null,
                    'notes' => trim((string) ($rec['note'] ?? '')) ?: null,
                    'is_active' => (bool) ($rec['active'] ?? true),
                    'revision' => max(1, (int) ($rec['rev'] ?? 1)),
                    'request_id' => ! empty($rec['requestId']) ? (string) $rec['requestId'] : null,
                    'last_reason' => (string) ($rec['reason'] ?? 'Import Sheets'),
                    'actor_name' => (string) ($rec['actor'] ?? 'Sheets Import'),
                ]
            );
            $n++;
        }

        return $n;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function importPapers(array $rows): int
    {
        $n = 0;
        foreach ($rows as $r) {
            $data = json_decode((string) ($r['Data'] ?? ''), true);
            if (! is_array($data) || empty($data['nama'])) {
                continue;
            }
            Paper::updateOrCreate(
                ['name' => trim((string) $data['nama'])],
                [
                    'length_cm' => (float) ($data['panjang'] ?? 0),
                    'width_cm' => (float) ($data['lebar'] ?? 0),
                    'gsm' => (float) ($data['gsm'] ?? 0),
                    'price_per_kg' => (int) round((float) ($data['harga'] ?? 0)),
                ]
            );
            $n++;
        }

        return $n;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function importRatePresets(array $rows): int
    {
        $n = 0;
        foreach ($rows as $r) {
            $data = json_decode((string) ($r['Data'] ?? ''), true);
            if (! is_array($data) || empty($data['nama'])) {
                continue;
            }
            $mode = ($data['mode'] ?? 'lengkap') === 'ongkos' ? 'ongkos' : 'lengkap';
            RatePreset::updateOrCreate(
                ['name' => trim((string) $data['nama']), 'mode' => $mode],
                [
                    'is_default' => (bool) ($data['isDefault'] ?? false),
                    'config_json' => $data,
                ]
            );
            $n++;
        }

        return $n;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function importQuotes(array $rows): int
    {
        $n = 0;
        foreach ($rows as $r) {
            $data = json_decode((string) ($r['Data'] ?? ''), true);
            if (! is_array($data) || empty($data['nama'])) {
                continue;
            }
            $mode = ($data['mode'] ?? 'lengkap') === 'ongkos' ? 'ongkos' : 'lengkap';
            $hasil = is_array($data['hasil'] ?? null) ? $data['hasil'] : [];

            Quote::updateOrCreate(
                [
                    'job_name' => trim((string) $data['nama']),
                    'mode' => $mode,
                    'oplah' => isset($data['oplah']) ? (int) $data['oplah'] : null,
                ],
                [
                    'customer_name' => trim((string) ($data['pelanggan'] ?? '')) ?: null,
                    'phone' => trim((string) ($data['kontak'] ?? '')) ?: null,
                    'unit' => trim((string) ($data['satuan'] ?? 'buku')) ?: 'buku',
                    'payload_json' => $data,
                    'result_json' => $hasil,
                    'total_cost' => (int) round((float) ($hasil['biaya'] ?? 0)),
                    'total_price' => (int) round((float) ($hasil['total'] ?? 0)),
                    'unit_price' => (float) ($hasil['unit'] ?? 0),
                ]
            );
            $n++;
        }

        return $n;
    }
}
