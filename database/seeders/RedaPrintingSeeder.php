<?php

namespace Database\Seeders;

use App\Models\BusinessSetting;
use App\Models\FinanceAccount;
use App\Models\OptionList;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class RedaPrintingSeeder extends Seeder
{
    public function run(): void
    {
        $password = config('security.admin_password');
        if (is_string($password) && $password !== '') {
            $admin = User::query()->firstOrNew(['email' => config('security.admin_email')]);
            if (! $admin->exists) {
                $admin->forceFill([
                    'name' => config('security.admin_name'),
                    'password' => Hash::make($password),
                    'email_verified_at' => now(),
                ])->save();
            }
        }

        // Info_Usaha default dari Code.js
        $settings = [
            'Nama_Usaha' => 'Reda Printing',
            'Alamat' => 'Jl. Kalibaru Timur IV No.4, Bungur, Senen, Jakarta Pusat',
            'Telepon' => '',
            'Email' => '',
            'Rekening' => 'BCA A/C 4780163394 a.n. Celestinus Tamo Ama Reda',
            'Penandatangan' => 'Celestinus Tamo Ama Reda',
            'Prefix_Nomor' => 'INV-RPE/',
            'Nomor_Terakhir' => '119',
            'Jatuh_Tempo_Hari' => '14',
            'Syarat_Bayar' => 'DP 50%, pelunasan saat barang diambil',
            'Toleransi' => 'Toleransi hasil cetak +/- 5% dari oplah',
            'Finance_Start_Date' => '2026-10-19',
        ];

        foreach ($settings as $key => $value) {
            BusinessSetting::query()->firstOrCreate(['key' => $key], ['value' => $value]);
        }

        // Pengaturan dropdown default dari Code.js & Keuangan.js
        $options = [
            'Jenis_Cetakan' => [
                'Buku',
                'Majalah',
                'Banner',
                'Nota/Form',
                'Brosur/Flyer',
                'Kemasan',
                'Lainnya',
                'Jasa Potong',
                'Finishing',
                'Jasa Lainnya',
            ],
            'Kertas' => [
                'AC 230',
                'AC 190',
                'AC 260',
                'HVS',
                'HVS 70 gr',
                'HVS 80 gr',
                'Book Paper 72 gr',
                'Art Paper 120 gr',
                'Art Paper 150 gr',
                'NCR',
            ],
            'Warna' => [
                'Separasi 1 Muka',
                'Separasi BBS',
                'BW 1 Muka',
                'BW BBS',
                '4 Warna (CMYK)',
                '2 Warna',
                'Khusus / Blok',
            ],
            'Mesin' => [
                'Mesin Ryobi 52 (4 Warna)',
                'Mesin Ryobi 52 (2 Warna)',
                'Mesin Ryobi 52 (1 Warna)',
                'Oliver 66 (2 Warna)',
                'Mesin potong / alat potong',
            ],
            'Bahan_Banner' => ['Flexi 280 gr', 'Flexi 340 gr', 'Albatros', 'Vinyl'],
            'Status_Produksi' => [
                'Baru',
                'File/Desain',
                'Proof',
                'Plat',
                'Cetak',
                'Finishing',
                'QC',
                'Siap Diambil',
                'Selesai',
                'Batal',
            ],
            'Prioritas' => ['Biasa', 'Urgent'],
            'Kategori_Keuangan' => [
                'Kertas',
                'Tinta',
                'Plat',
                'Bahan banner',
                'Jasa produksi luar',
                'Listrik',
                'Air',
                'Internet',
                'Transportasi',
                'Gaji dan upah',
                'Bonus karyawan',
                'Servis mesin',
                'Sparepart',
                'Peralatan',
                'Sewa',
                'Lainnya',
            ],
        ];

        foreach ($options as $category => $labels) {
            foreach ($labels as $index => $label) {
                OptionList::query()->firstOrCreate(
                    ['category' => $category, 'label' => $label],
                    ['sort_order' => $index + 1, 'is_active' => true]
                );
            }
        }

        // Kas_Rekening default dari Keuangan.js
        FinanceAccount::query()->firstOrCreate(
            ['code' => 'KAS-TUNAI'],
            ['name' => 'Kas tunai', 'opening_balance' => null, 'is_active' => true, 'revision' => 1, 'last_reason' => 'Akun awal']
        );
        FinanceAccount::query()->firstOrCreate(
            ['code' => 'BANK-OPERASIONAL'],
            ['name' => 'Rekening operasional', 'opening_balance' => null, 'is_active' => true, 'revision' => 1, 'last_reason' => 'Akun awal']
        );
    }
}
