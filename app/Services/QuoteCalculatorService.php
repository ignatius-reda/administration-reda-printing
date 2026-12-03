<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class QuoteCalculatorService
{
    /**
     * Exact parity with Penawaran.js hitungPenawaran_().
     *
     * @return array{lines: array<int, array{name: string, qty: float, rate: float, total: float}>, qty: float, biaya: float, gain: float, total: float, unit: float}
     */
    public function calculate(array $d): array
    {
        $lines = [];
        $num = function (array $arr, string $key): float {
            $v = (float) ($arr[$key] ?? 0);
            if (! is_finite($v) || $v < 0 || $v > 1e12) {
                throw ValidationException::withMessages([$key => "Periksa angka {$key}."]);
            }

            return $v;
        };

        $pos = function (string $name, float $qty, float $rate) use (&$lines): void {
            if ($qty > 0 && $rate > 0) {
                $lines[] = ['name' => $name, 'qty' => $qty, 'rate' => $rate, 'total' => $qty * $rate];
            }
        };

        $paper = function (string $name, float $sheets, array $o) use ($num, $pos): void {
            if ($sheets <= 0) {
                return;
            }
            $kg = $sheets * $num($o, 'panjang') * $num($o, 'lebar') * $num($o, 'gsm') / 1e7;
            $pos($name.' (kg)', $kg, $num($o, 'harga'));
        };

        $mode = (string) ($d['mode'] ?? 'lengkap');
        $qty = $num($d, 'oplah');
        $f = is_array($d['fields'] ?? null) ? $d['fields'] : [];
        $v = fn (string $k): float => $num($f, $k);

        if ($mode === 'lengkap') {
            $perLembar = $v('perLembar') ?: 1;
            $sheets = $v('halaman') / $perLembar;
            $bahan = $v('bahan');
            $up = $v('up') ?: 1;
            $perCover = $v('perCover') ?: 1;

            $paper('Kertas isi', $sheets * $bahan / $up, is_array($d['isi'] ?? null) ? $d['isi'] : []);
            $paper('Kertas cover', $v('cover') / $perCover, is_array($d['cover'] ?? null) ? $d['cover'] : []);

            $pos('Plat isi', $v('plat') * $sheets, $v('hargaPlat'));
            $pos('Cetak isi', $v('plat') * $sheets, $v('cetak'));
            $pos('Druk isi', $v('plat') * $sheets * max(0, $bahan - $v('pengurang')), $v('druk'));
            $pos('Plat cover', $v('platCover'), $v('hargaPlatCover'));
            $pos('Cetak cover', $v('platCover'), $v('cetakCover'));
            $pos('Druk cover', $v('platCover') * max(0, $v('cover') - $v('pengurang')), $v('drukCover'));

            $lipat = max(0, $bahan * $sheets - 3000) * $v('faktor') * $v('tarifLipat') + $v('tetap');
            $pos('Lipat', 1, $lipat);
            $pos('Komplit', 1, $lipat / 2);
            $pos('Bending', $v('tinggi') * $v('tebal') * $bahan, $v('bending'));
            $pos('Wrapping', $v('tinggiWrap') * $v('tebal') * $bahan, $v('wrapping'));
            $pos('Kirim', 1, $v('kirim'));
        } elseif ($mode === 'ongkos') {
            $qty = 0;
            $folded = false;
            foreach (($d['plats'] ?? []) as $i => $p) {
                $pArr = is_array($p) ? $p : [];
                $q = $num($pArr, 'oplah');
                $plates = $num($pArr, 'plat') * $num($pArr, 'set');
                $suffix = ' '.($i + 1);
                $qty += $q;
                $pos('Plat'.$suffix, $plates, ($pArr['owner'] ?? 'reda') === 'customer' ? 0 : $num($pArr, 'harga'));
                $pos('Cetak'.$suffix, $plates, $num($pArr, 'cetak'));
                $pos('Druk'.$suffix, $plates * max(0, $q - 1000), $v('druk'));
                if ($num($pArr, 'lipat') > 0) {
                    $folded = true;
                    $pos('Lipat'.$suffix, max(0, $q - 3000) * $num($pArr, 'lipat'), $num($pArr, 'tarif'));
                }
            }
            if ($folded) {
                $pos('Biaya tetap lipat', 1, 150000);
            }
            $pos('Potong (kg)', $v('berat'), $v('potong'));
        } else {
            throw ValidationException::withMessages(['mode' => 'Pilih jenis penawaran.']);
        }

        foreach (($d['extra'] ?? []) as $p) {
            if (! is_array($p)) {
                continue;
            }
            $pos(trim((string) ($p['nama'] ?? '')) ?: 'Biaya tambahan', $num($p, 'qty'), $num($p, 'harga'));
        }

        $biaya = array_reduce($lines, fn (float $acc, array $line) => $acc + $line['total'], 0.0);
        $gain = $biaya * $num($d, 'persen') / 100;
        $total = $biaya + $gain - $num($d, 'diskon');
        $step = $num($d, 'bulat');

        if (! is_finite($total) || $total < 0 || $total > 1e12) {
            throw ValidationException::withMessages(['diskon' => 'Periksa diskon dan total penawaran.']);
        }

        $unit = $qty > 0 ? $total / $qty : 0.0;
        if ($step > 0) {
            $unit = ceil($unit / $step) * $step;
        }

        return [
            'lines' => $lines,
            'qty' => $qty,
            'biaya' => $biaya,
            'gain' => $gain,
            'total' => $total,
            'unit' => $unit,
        ];
    }
}
