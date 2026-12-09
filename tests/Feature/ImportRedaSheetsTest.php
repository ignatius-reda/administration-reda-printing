<?php

namespace Tests\Feature;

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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class ImportRedaSheetsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_and_one_time_xlsx_import_preserve_operational_changes(): void
    {
        $xlsxPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'reda_test_import_'.uniqid().'.xlsx';

        $this->createSampleXlsx($xlsxPath, [
            'Info_Usaha' => [
                ['Key', 'Value'],
                ['Nama_Usaha', 'REDA PRINTING'],
                ['Nomor_Terakhir', '145'],
            ],
            'Pengaturan' => [
                ['Jenis_Cetakan', 'Kertas'],
                ['Buku', 'HVS 70'],
                ['Majalah', 'AP 150'],
            ],
            'Customers' => [
                ['ID_Customer', 'Nama', 'Kontak', 'Alamat', 'NPWP', 'Catatan'],
                ['CUST-001', 'PT Penerbit Nusantara', '08123456789', 'Jakarta', '', 'Klien tetap'],
            ],
            'Orders' => [
                ['No_Job', 'Tanggal_Masuk', 'Deadline', 'Prioritas', 'ID_Customer', 'Nama_Customer', 'Kontak', 'Judul', 'Jenis', 'Diterima_Oleh', 'Subtotal', 'Diskon', 'PPN_Persen', 'Total', 'Dibayar', 'Sisa', 'Status_Produksi', 'Biaya_Bahan', 'Biaya_Lain', 'Margin', 'Biaya_Tambahan', 'Tgl_Invoice', 'Jatuh_Tempo', 'Jumlah_Buku', 'Satuan_Jumlah'],
                ['INV-RPE/145', '15/11/2026', '20/11/2026', 'Mendesak', 'CUST-001', 'PT Penerbit Nusantara', '08123456789', 'Buku Panduan', 'Buku', 'Reda', '5000000', '0', '0', '5000000', '2000000', '3000000', 'Proses', '1800000', '200000', '3000000', '0', '16/11/2026', '30/11/2026', '1000', 'buku'],
            ],
            'Job_Details' => [
                ['No_Job', 'No', 'Jenis_Cetakan', 'Judul', 'Ukuran_Kertas', 'Kertas', 'Jumlah', 'Warna'],
                ['INV-RPE/145', '1', 'Buku', 'ISI BUKU', '65 x 100', 'HVS 70', '5000', '4/4'],
            ],
            'Invoice_Items' => [
                ['No_Job', 'No', 'Tipe', 'Deskripsi', 'Qty', 'Satuan', 'Harga', 'Subtotal', 'Mode_Hitung'],
                ['INV-RPE/145', '1', 'Cetak', 'Cetak Isi', '100', 'plat', '50000', '5000000', 'unit'],
            ],
            'Kas_Rekening' => [
                ['ID', 'Rev', 'Request_ID', 'JSON'],
                ['KAS-TUNAI', '1', '', json_encode(['id' => 'KAS-TUNAI', 'rev' => 1, 'name' => 'Kas Tunai', 'opening' => 1000000, 'active' => true])],
                ['KAS-TUNAI', '2', '', json_encode(['id' => 'KAS-TUNAI', 'rev' => 2, 'name' => 'Kas Tunai Utama', 'opening' => 2500000, 'active' => true])],
            ],
            'Karyawan' => [
                ['ID', 'Rev', 'Request_ID', 'JSON'],
                ['EMP-1', '1', '', json_encode(['id' => 'EMP-1', 'rev' => 1, 'name' => 'Budi Operator', 'role' => 'Operator', 'salary' => 4500000, 'active' => true])],
            ],
            'Pinjaman' => [
                ['ID', 'Rev', 'Request_ID', 'JSON'],
                ['LOAN-1', '1', '', json_encode(['id' => 'LOAN-1', 'rev' => 1, 'name' => 'Kredit Mesin', 'lender' => 'Bank BCA', 'opening' => 20000000, 'installment' => 2000000, 'active' => true])],
            ],
            'Pembayaran' => [
                ['Tanggal', 'No_Job', 'Jumlah', 'Metode', 'Catatan', 'ID_Pembayaran', 'Rekening', 'Request_ID'],
                ['16/11/2026', 'INV-RPE/145', '2000000', 'Transfer', 'DP awal', 'pay-145-dp', 'KAS-TUNAI', 'req-pay-1'],
            ],
            'Buku_Kas' => [
                ['ID', 'Rev', 'Request_ID', 'JSON'],
                ['ENT-1', '1', 'req-ent-1', json_encode(['id' => 'ENT-1', 'rev' => 1, 'kind' => 'EXPENSE', 'date' => '2026-11-16', 'accountId' => 'KAS-TUNAI', 'desc' => 'Beli tinta', 'category' => 'Bahan', 'amount' => 350000, 'active' => true])],
            ],
            'DaftarKertas' => [
                ['ID', 'Data'],
                ['paper-1', json_encode(['nama' => 'HVS 70 Plano', 'panjang' => 65, 'lebar' => 100, 'gsm' => 70, 'harga' => 16500])],
            ],
            'PresetTarif' => [
                ['ID', 'Data'],
                ['preset-1', json_encode(['nama' => 'Standar Offset', 'mode' => 'lengkap', 'isDefault' => true, 'fields' => ['hargaPlat' => 45000]])],
            ],
            'Penawaran' => [
                ['ID', 'Data'],
                ['quote-1', json_encode(['nama' => 'Penawaran Buku Panduan', 'mode' => 'lengkap', 'oplah' => 1000, 'satuan' => 'buku', 'pelanggan' => 'PT Penerbit Nusantara', 'hasil' => ['biaya' => 3500000, 'total' => 4500000, 'unit' => 4500]])],
            ],
        ]);

        try {
            // 1. Dry-run tidak menulis ke DB
            $this->artisan('reda:import-xlsx', ['path' => $xlsxPath, '--dry-run' => true])
                ->assertSuccessful();

            $this->assertSame(0, Order::count());
            $this->assertSame(0, Customer::count());

            // 2. Import pertama
            $this->artisan('reda:import-xlsx', ['path' => $xlsxPath])
                ->assertSuccessful();

            $this->assertSame('145', BusinessSetting::where('key', 'Nomor_Terakhir')->value('value'));
            $this->assertSame(4, OptionList::count());
            $this->assertSame(1, Customer::count());
            $this->assertSame(1, Order::count());
            $this->assertSame('real', Order::first()->segment);
            $this->assertSame('2026-11-15', Order::first()->entry_date->toDateString());
            $this->assertSame(1, JobDetail::count());
            $this->assertSame(1, InvoiceItem::count());
            $this->assertSame('Kas Tunai Utama', FinanceAccount::where('code', 'KAS-TUNAI')->value('name'));
            $this->assertSame(2500000, FinanceAccount::where('code', 'KAS-TUNAI')->value('opening_balance'));
            $this->assertSame(1, Employee::count());
            $this->assertSame(1, Loan::count());
            $this->assertSame(1, Payment::count());
            $this->assertSame(1, FinanceEntry::count());
            $this->assertSame(1, Paper::count());
            $this->assertSame(1, RatePreset::count());
            $this->assertSame(1, Quote::count());

            $order = Order::firstOrFail();
            $payment = Payment::firstOrFail();
            $order->update(['production_status' => 'Selesai', 'paid' => 0, 'remaining' => 5000000]);
            $payment->update(['is_active' => false, 'revision' => 2]);

            $this->artisan('reda:import-xlsx', ['path' => $xlsxPath])
                ->assertFailed();

            $this->assertDatabaseHas('business_settings', ['key' => 'legacy_xlsx_imported']);
            BusinessSetting::query()->where('key', 'legacy_xlsx_imported')->delete();

            $this->artisan('reda:import-xlsx', ['path' => $xlsxPath])
                ->assertFailed();
            $this->assertDatabaseMissing('business_settings', ['key' => 'legacy_xlsx_imported']);

            $this->assertSame('Selesai', $order->fresh()->production_status);
            $this->assertSame(5000000, $order->fresh()->remaining);
            $this->assertFalse($payment->fresh()->is_active);
            $this->assertSame(2, $payment->fresh()->revision);
            $this->assertSame(1, Order::count());
            $this->assertSame(1, JobDetail::count());
            $this->assertSame(1, InvoiceItem::count());
            $this->assertSame(1, Payment::count());
            $this->assertSame(1, FinanceEntry::count());
            $this->assertSame(1, Paper::count());
            $this->assertSame(1, RatePreset::count());
            $this->assertSame(1, Quote::count());
        } finally {
            @unlink($xlsxPath);
        }
    }

    /**
     * Build a minimal valid OOXML .xlsx file for testing without external packages.
     *
     * @param  array<string, list<list<string>>>  $sheets
     */
    private function createSampleXlsx(string $path, array $sheets): void
    {
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $sheetNames = array_keys($sheets);
        $wbSheetsXml = '';
        $relsXml = '';

        foreach ($sheetNames as $idx => $name) {
            $num = $idx + 1;
            $rid = 'rId'.$num;
            $wbSheetsXml .= '<sheet name="'.htmlspecialchars($name, ENT_XML1).'" sheetId="'.$num.'" r:id="'.$rid.'"/>';
            $relsXml .= '<Relationship Id="'.$rid.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$num.'.xml"/>';

            $rowsXml = '';
            foreach ($sheets[$name] as $rIdx => $row) {
                $rNum = $rIdx + 1;
                $cellsXml = '';
                foreach ($row as $cIdx => $val) {
                    $col = $this->colLetter($cIdx);
                    $cellsXml .= '<c r="'.$col.$rNum.'" t="inlineStr"><is><t>'.htmlspecialchars((string) $val, ENT_XML1).'</t></is></c>';
                }
                $rowsXml .= '<row r="'.$rNum.'">'.$cellsXml.'</row>';
            }

            $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
                .$rowsXml
                .'</sheetData></worksheet>';
            $zip->addFromString("xl/worksheets/sheet{$num}.xml", $sheetXml);
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'</Types>');

        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');

        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$wbSheetsXml.'</sheets></workbook>');

        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$relsXml.'</Relationships>');

        $zip->close();
    }

    private function colLetter(int $index): string
    {
        $letter = '';
        $n = $index + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letter = chr(65 + $rem).$letter;
            $n = intdiv($n - 1, 26);
        }

        return $letter;
    }
}
