<?php

namespace App\Services;

use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\Order;
use Illuminate\Validation\ValidationException;

class OrderCalculationService
{
    public const LIPAT_BATAS = 3000;

    public const LIPAT_FIX = 150000;

    public const LIPAT_DRUK = 10;

    public function nextJobNumber(): string
    {
        $sequence = $this->lockJobSequence();
        $prefix = $this->jobPrefix();
        $max = (int) ($sequence->value ?: 119);
        $existing = Order::query()
            ->where('job_no', 'like', $prefix.'%')
            ->pluck('job_no');

        foreach ($existing as $jobNo) {
            $num = (int) substr($jobNo, strlen($prefix));
            if ($num > $max) {
                $max = $num;
            }
        }

        $next = $max + 1;
        $sequence->update(['value' => (string) $next]);

        return $prefix.$next;
    }

    public function lockJobSequence(): BusinessSetting
    {
        $key = ['key' => 'Nomor_Terakhir'];
        BusinessSetting::query()->toBase()->upsert(
            [$key + ['value' => '119', 'created_at' => now(), 'updated_at' => now()]],
            ['key'],
            ['key'],
        );

        return BusinessSetting::query()->where($key)->lockForUpdate()->firstOrFail();
    }

    public function preserveJobNumber(BusinessSetting $sequence, string $jobNo): void
    {
        $prefix = $this->jobPrefix();
        if (strncasecmp($jobNo, $prefix, strlen($prefix)) === 0) {
            $number = (int) substr($jobNo, strlen($prefix));
            if ($number > (int) ($sequence->value ?: 119)) {
                $sequence->update(['value' => (string) $number]);
            }
        }
    }

    private function jobPrefix(): string
    {
        return BusinessSetting::getValue('Prefix_Nomor', 'INV-RPE/') ?: 'INV-RPE/';
    }

    public function upsertCustomer(string $name, ?string $phone, ?string $address): Customer
    {
        $trimmed = trim($name);
        $existing = Customer::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($trimmed)])
            ->first();

        if ($existing) {
            $updates = [];
            if ($phone !== null && trim($phone) !== '' && trim($phone) !== (string) $existing->phone) {
                $updates['phone'] = trim($phone);
            }
            if ($address !== null && trim($address) !== '' && trim($address) !== (string) $existing->address) {
                $updates['address'] = trim($address);
            }
            if ($updates !== []) {
                $existing->update($updates);
            }

            return $existing;
        }

        $nextNum = Customer::query()->count() + 1;
        do {
            $code = 'C'.str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);
            $nextNum++;
        } while (Customer::query()->where('customer_code', $code)->exists());

        return Customer::create([
            'customer_code' => $code,
            'name' => $trimmed,
            'phone' => $phone ? trim($phone) : null,
            'address' => $address ? trim($address) : null,
        ]);
    }

    /**
     * @return array{fix: int, sisa: float, druk: int, total: int}
     */
    public function calculateLipat(float $sheets, int $folds): array
    {
        $sisa = max(0, $sheets - self::LIPAT_BATAS);
        $druk = (int) round($folds * self::LIPAT_DRUK * $sisa);

        return [
            'fix' => self::LIPAT_FIX,
            'sisa' => $sisa,
            'druk' => $druk,
            'total' => self::LIPAT_FIX + $druk,
        ];
    }

    /**
     * Structured invoice row calculation (no eval).
     *
     * @return array{qty: float, price: float, total: int, mode: string, components: array<int, array{name: string, value: float}>, fixed: int, formula: string}
     */
    public function calculateInvoiceItem(array $item): array
    {
        $qty = (float) ($item['qty'] ?? 0);
        $mode = (string) ($item['calc_mode'] ?? 'unit');

        if ($qty <= 0 || $qty > 1e9) {
            throw ValidationException::withMessages(['items' => 'Jumlah invoice harus lebih dari nol.']);
        }
        if (! in_array($mode, ['unit', 'sum', 'fixed', 'direct'], true)) {
            throw ValidationException::withMessages(['items' => 'Cara hitung invoice tidak valid.']);
        }

        $price = max(0, (float) ($item['unit_price'] ?? 0));
        $fixed = 0;
        $components = [];

        if ($mode === 'sum') {
            $rawComponents = $item['components_json'] ?? [];
            if (! is_array($rawComponents) || count($rawComponents) === 0 || count($rawComponents) > 20) {
                throw ValidationException::withMessages(['items' => 'Isi 1–20 komponen harga untuk mode penjumlahan.']);
            }
            $price = 0;
            $parts = [];
            foreach ($rawComponents as $c) {
                $cname = trim((string) ($c['name'] ?? ''));
                $cval = max(0, (float) ($c['value'] ?? 0));
                if ($cname === '') {
                    throw ValidationException::withMessages(['items' => 'Nama komponen harga wajib diisi.']);
                }
                $components[] = ['name' => $cname, 'value' => $cval];
                $price += $cval;
                $parts[] = $cname.' '.number_format($cval, 0, ',', '.');
            }
            $formula = '('.implode(' + ', $parts).') × '.$qty;
        } elseif ($mode === 'fixed') {
            $fixed = (int) round(max(0, (float) ($item['fixed_cost'] ?? 0)));
            $formula = number_format($fixed, 0, ',', '.').' + ('.number_format($price, 0, ',', '.').' × '.$qty.')';
        } elseif ($mode === 'direct') {
            $qty = 1;
            $formula = 'Borongan '.number_format($price, 0, ',', '.');
        } else {
            $formula = number_format($price, 0, ',', '.').' × '.$qty;
        }

        $total = (int) round($fixed + ($price * ($mode === 'direct' ? 1 : $qty)));
        if (mb_strlen($formula) > 255) {
            throw ValidationException::withMessages(['items' => 'Ringkas nama komponen harga agar rumus maksimal 255 karakter.']);
        }
        $allowZero = (string) ($item['item_type'] ?? '') === 'Model';
        if (($allowZero ? $total < 0 : $total <= 0) || $total > 1_000_000_000_000) {
            throw ValidationException::withMessages(['items' => 'Total baris tagihan harus positif dan maksimal 1 triliun.']);
        }

        return [
            'qty' => $qty,
            'price' => $price,
            'total' => $total,
            'mode' => $mode,
            'components' => $components,
            'fixed' => $fixed,
            'formula' => $formula,
        ];
    }

    /**
     * @return array{kalkulasi: array{rows: array<int, array<string, mixed>>, mode: string, nilai: float}, biaya: int, keuntungan: int, total: int, harga: float}
     */
    public function calculateRealProduction(array $input, int $quantity): array
    {
        if ($quantity <= 0 || $quantity > 1_000_000_000) {
            throw ValidationException::withMessages(['quantity_count' => 'Jumlah produk harus bilangan bulat positif untuk Terima Jadi.']);
        }

        $rawRows = $input['rows'] ?? [];
        if (! is_array($rawRows) || count($rawRows) === 0 || count($rawRows) > 100) {
            throw ValidationException::withMessages(['calculation' => 'Isi 1–100 komponen biaya produksi.']);
        }

        $biaya = 0;
        $rows = [];
        foreach ($rawRows as $row) {
            $nama = trim((string) ($row['nama'] ?? ''));
            $satuan = trim((string) ($row['satuan'] ?? ''));
            $qty = (float) ($row['qty'] ?? 0);
            $harga = (int) round((float) ($row['harga'] ?? 0));
            if ($nama === '' || $qty <= 0 || $harga < 0) {
                throw ValidationException::withMessages(['calculation' => 'Lengkapi nama, jumlah positif, dan harga komponen biaya.']);
            }
            $lineCost = $qty * $harga;
            if (! is_finite($lineCost) || $lineCost > 1e12 || $biaya + $lineCost > 1e12) {
                throw ValidationException::withMessages(['calculation' => 'Total biaya produksi maksimal 1 triliun.']);
            }
            $biaya += (int) round($lineCost);
            $rows[] = ['nama' => $nama, 'satuan' => $satuan, 'qty' => $qty, 'harga' => $harga];
        }

        $mode = (string) ($input['mode'] ?? 'persen');
        if (! in_array($mode, ['persen', 'rupiah'], true)) {
            throw ValidationException::withMessages(['calculation' => 'Mode keuntungan tidak valid.']);
        }
        $nilai = max(0, (float) ($input['nilai'] ?? 0));
        $profit = $mode === 'persen' ? ($biaya * $nilai / 100) : $nilai;
        if (! is_finite($profit) || $profit > 1e12) {
            throw ValidationException::withMessages(['calculation' => 'Keuntungan maksimal 1 triliun.']);
        }
        $keuntungan = (int) round($profit);
        $total = $biaya + $keuntungan;
        if (! is_finite((float) $biaya) || $biaya < 0 || $biaya > 1e12 || ! is_finite((float) $total) || $total <= 0 || $total > 1e12) {
            throw ValidationException::withMessages(['calculation' => 'Biaya dan harga jual harus valid, positif, dan maksimal 1 triliun.']);
        }

        return [
            'kalkulasi' => ['rows' => $rows, 'mode' => $mode, 'nilai' => $nilai],
            'biaya' => $biaya,
            'keuntungan' => $keuntungan,
            'total' => $total,
            'harga' => $total / $quantity,
        ];
    }

    public function syncOrderPayments(Order $order): void
    {
        $paid = (int) $order->payments()->where('is_active', true)->sum('amount');
        $order->update([
            'paid' => $paid,
            'remaining' => (int) $order->total - $paid,
        ]);
    }
}
