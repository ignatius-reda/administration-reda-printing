<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class QuoteCalculatorService
{
    private function platesPerSet(array $component, float $manual): float
    {
        if (preg_match('/^([0-9]+)\s*\/\s*([0-9]+)$/D', trim($component['unit_plat'] ?? ''), $parts)) {
            $resolved = (float) $parts[1] + (float) $parts[2];
            if ($resolved > 0 && $resolved <= 1e9) {
                return $resolved;
            }
        }

        return $manual;
    }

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
        $perComponent = $mode === 'ongkos' && ! empty($d['ongkos_per_component']);
        $components = [];
        $qty = $num($d, 'oplah');
        $f = is_array($d['fields'] ?? null) ? $d['fields'] : [];
        $v = fn (string $k): float => $num($f, $k);

        if ($mode === 'lengkap') {
            $perLembar = $v('perLembar') ?: 1;
            $halaman = $v('halaman');
            $sheets = $halaman / $perLembar;
            $plateSheets = $halaman / ($v('perLembarPlat') ?: $perLembar);
            $bahan = $v('bahan');
            $totalBahanKertas = $sheets * $bahan;
            $up = $v('up') ?: 1;
            $perCover = $v('perCover') ?: 1;

            $innerPaper = is_array($d['isi'] ?? null) ? $d['isi'] : [];
            $rim = $totalBahanKertas / $up / 500;
            $rimPrice = $num($innerPaper, 'panjang') * $num($innerPaper, 'lebar') * $num($innerPaper, 'gsm') * ($num($innerPaper, 'harga') / 20_000);
            $pos('Kertas isi (rim)', $rim, $rimPrice);
            $paper('Kertas cover', $v('cover') / $perCover, is_array($d['cover'] ?? null) ? $d['cover'] : []);

            $pos('Plat isi', $v('plat') * $plateSheets, $v('hargaPlat'));
            $pos('Cetak isi', $v('plat') * $plateSheets, $v('cetak'));
            $drukBahan = $halaman === 1.0 ? $totalBahanKertas : $bahan;
            $pos('Druk isi', $v('plat') * $plateSheets * max(0, $drukBahan - $v('pengurang')), $v('druk'));
            $pos('Plat cover', $v('platCover'), $v('hargaPlatCover'));
            $pos('Cetak cover', $v('platCover'), $v('cetakCover'));
            $pos('Druk cover', $v('platCover') * max(0, $v('cover') - $v('pengurang')), $v('drukCover'));

            $lipat = max(0, $totalBahanKertas - 3000) * $v('faktor') * $v('tarifLipat') + $v('tetap');
            $pos('Lipat', 1, $lipat);
            $pos('Komplit', 1, $lipat / 2);
            $pos('Bending', $v('tinggi') * $v('tebal') * $bahan, $v('bending'));
            $pos('Wrapping', $v('tinggiWrap') * $v('tebal') * $bahan, $v('wrapping'));
            $pos('Kirim', 1, $v('kirim'));
        } elseif ($mode === 'ongkos') {
            $qty = 0;
            $folded = false;
            $remainingFoldThreshold = 3000;
            foreach (($d['plats'] ?? []) as $i => $p) {
                $pArr = is_array($p) ? $p : [];
                $q = $num($pArr, 'oplah');
                $perSet = $num($pArr, 'plat');
                $plates = ($perComponent ? $this->platesPerSet($pArr, $perSet) : $perSet) * $num($pArr, 'set');
                $suffix = ' '.($i + 1);
                $firstLine = count($lines);
                $qty += $q;
                $pos('Plat'.$suffix, $plates, ($pArr['owner'] ?? 'reda') === 'customer' ? 0 : $num($pArr, 'harga'));
                $pos('Cetak'.$suffix, $plates, $num($pArr, 'cetak'));
                $pos('Druk'.$suffix, $plates * max(0, $q - 1000), $perComponent ? $num($pArr, 'druk') : $v('druk'));
                $foldQty = max(0, $q - $remainingFoldThreshold);
                $remainingFoldThreshold = max(0, $remainingFoldThreshold - $q);
                $foldFactor = $num($pArr, 'lipat');
                if ($foldFactor > 0) {
                    $folded = $folded || $q > 0;
                    $pos('Lipat'.$suffix, $foldQty * $foldFactor, $num($pArr, 'tarif'));
                }
                if ($perComponent) {
                    $pos('Potong'.$suffix, $num($pArr, 'berat'), $num($pArr, 'potong'));
                    $components[] = [
                        'plates' => $plates,
                        'subtotal' => array_sum(array_column(array_slice($lines, $firstLine), 'total')),
                        'persen' => $num($pArr, 'persen'),
                        'diskon' => $num($pArr, 'diskon'),
                    ];
                }
            }
            if ($folded) {
                $pos('Biaya tetap lipat', 1, 150000);
                if ($perComponent) {
                    $components[0]['subtotal'] += 150000;
                }
            }
            if (! $perComponent) {
                $pos('Potong (kg)', $v('berat'), $v('potong'));
            }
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
        foreach ($components as &$component) {
            $component['gain'] = $component['subtotal'] * $component['persen'] / 100;
            $component['total'] = $component['subtotal'] + $component['gain'];
            $component['net'] = $component['total'] - $component['diskon'];
        }
        unset($component);

        $gain = $perComponent ? array_sum(array_column($components, 'gain')) : $biaya * $num($d, 'persen') / 100;
        $discount = $perComponent ? array_sum(array_column($components, 'diskon')) : $num($d, 'diskon');
        $total = $biaya + $gain - $discount;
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
            ...($perComponent ? ['components' => $components, 'discount' => $discount] : []),
        ];
    }

    /**
     * Build clean customer-facing invoice items from a saved Quote payload & result.
     * Hides Margin lines and unused Rp0 lines while preserving informative notes
     * (such as customer-supplied plates) and item formula subtitles.
     *
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     subtotal: int,
     *     discount: int,
     *     material_cost: int,
     *     calculation_json: array<string, mixed>|null
     * }
     */
    public function buildCustomerInvoiceItems(array $payload, array $result, string $jobName, string $unit): array
    {
        $mode = (string) ($payload['mode'] ?? 'lengkap');
        $biaya = (int) round((float) ($result['biaya'] ?? 0));
        $gain = (int) round((float) ($result['gain'] ?? 0));
        $persen = (float) ($payload['persen'] ?? 0);
        $rawDiscount = (int) round((float) ($payload['diskon'] ?? 0));
        $targetSubtotal = max(0, $biaya + $gain);
        $qty = max(1, (int) round((float) ($result['qty'] ?? 1)));

        if ($mode === 'lengkap') {
            $unitPrice = $qty > 0 ? round($targetSubtotal / $qty, 2) : (float) $targetSubtotal;
            $calcRows = [];
            foreach (($result['lines'] ?? []) as $line) {
                $calcRows[] = [
                    'nama' => (string) ($line['name'] ?? 'Biaya'),
                    'satuan' => '',
                    'qty' => (float) ($line['qty'] ?? 1),
                    'harga' => (float) ($line['rate'] ?? 0),
                ];
            }

            return [
                'items' => [[
                    'line_no' => 1,
                    'item_type' => 'Produk',
                    'description' => $jobName,
                    'qty' => $qty,
                    'unit' => $unit ?: 'buku',
                    'unit_price' => $unitPrice,
                    'subtotal' => $targetSubtotal,
                    'folds' => null,
                    'calc_mode' => 'unit',
                    'components_json' => [],
                    'fixed_cost' => 0,
                    'formula_text' => '',
                ]],
                'subtotal' => $targetSubtotal,
                'discount' => min($rawDiscount, $targetSubtotal),
                'material_cost' => $biaya,
                'calculation_json' => [
                    'rows' => $calcRows,
                    'mode' => 'persen',
                    'nilai' => $persen,
                ],
            ];
        }

        // Mode: ongkos — itemized breakdown per component, no Margin line, no unused Rp0 lines
        $f = is_array($payload['fields'] ?? null) ? $payload['fields'] : [];
        $v = fn (string $k): float => (float) ($f[$k] ?? 0);
        $fmt = fn (float $n): string => number_format($n, 0, ',', '.');

        $items = [];
        $components = $result['components'] ?? null;
        $componentRates = [];
        $lineSubtotal = fn (float $value) => $components === null ? (int) round($value) : $value;
        $extraLines = collect($payload['extra'] ?? [])->filter(fn ($extra) => is_array($extra)
            && (float) ($extra['qty'] ?? 0) > 0
            && (float) ($extra['harga'] ?? 0) > 0)->count();
        // Extras can use the same names as built-in lines and are appended after them.
        $quoteLines = collect($result['lines'] ?? [])->slice(0, $extraLines > 0 ? -$extraLines : null)->keyBy('name');

        foreach (($payload['plats'] ?? []) as $i => $p) {
            $pArr = is_array($p) ? $p : [];
            $num = $i + 1;
            $compName = trim((string) ($pArr['nama'] ?? ''));
            $suffix = $compName !== '' ? " {$num} — {$compName}" : " {$num}";
            $oplah = (float) ($pArr['oplah'] ?? 0);
            $plates = $components[$i]['plates'] ?? (float) ($pArr['plat'] ?? 0) * (float) ($pArr['set'] ?? 0);
            $owner = (string) ($pArr['owner'] ?? 'reda');
            $harga = (float) ($pArr['harga'] ?? 0);
            $cetak = (float) ($pArr['cetak'] ?? 0);
            $lipatFaktor = (float) ($pArr['lipat'] ?? 0);

            if ($plates > 0 && $owner === 'customer') {
                $items[] = [
                    'item_type' => 'Model',
                    'description' => 'Model'.$suffix,
                    'qty' => $plates,
                    'unit' => 'plat',
                    'unit_price' => 0.0,
                    'subtotal' => 0,
                    'folds' => null,
                    'calc_mode' => 'unit',
                    'components_json' => [],
                    'fixed_cost' => 0,
                    'formula_text' => $fmt($plates).' plat · disediakan customer',
                ];
            } elseif ($plates > 0 && $harga > 0) {
                $sub = $lineSubtotal($plates * $harga);
                $items[] = [
                    'item_type' => 'Model',
                    'description' => 'Model'.$suffix,
                    'qty' => $plates,
                    'unit' => 'plat',
                    'unit_price' => $harga,
                    'subtotal' => $sub,
                    'folds' => null,
                    'calc_mode' => 'unit',
                    'components_json' => [],
                    'fixed_cost' => 0,
                    'formula_text' => $fmt($plates).' plat × Rp '.$fmt($harga),
                ];
            }

            if ($plates > 0 && $cetak > 0) {
                $sub = $lineSubtotal($plates * $cetak);
                $items[] = [
                    'item_type' => 'Ongkos Cetak',
                    'description' => 'Ongkos cetak'.$suffix,
                    'qty' => $plates,
                    'unit' => 'plat',
                    'unit_price' => $cetak,
                    'subtotal' => $sub,
                    'folds' => null,
                    'calc_mode' => 'unit',
                    'components_json' => [],
                    'fixed_cost' => 0,
                    'formula_text' => $fmt($plates).' plat × Rp '.$fmt($cetak).' (1.000 lembar pertama)',
                ];
            }

            $dasar = max(0.0, $oplah - 1000);
            $drukRate = $components === null ? $v('druk') : (float) ($quoteLines->get('Druk '.$num)['rate'] ?? 0);
            if ($plates > 0 && $dasar > 0 && $drukRate > 0) {
                $sub = $lineSubtotal($dasar * $plates * $drukRate);
                $items[] = [
                    'item_type' => 'Druk',
                    'description' => 'Druk'.$suffix,
                    'qty' => $dasar,
                    'unit' => 'lembar',
                    'unit_price' => $drukRate,
                    'subtotal' => $sub,
                    'folds' => (int) round($plates),
                    'calc_mode' => 'unit',
                    'components_json' => [],
                    'fixed_cost' => 0,
                    'formula_text' => $fmt($dasar).' × '.$fmt($plates).' plat × Rp '.$fmt($drukRate),
                ];
            }

            $foldLine = $quoteLines->get('Lipat '.$num);
            if ($foldLine && $lipatFaktor > 0) {
                $kena = $foldLine['qty'] / $lipatFaktor;
                $tarifLipat = $foldLine['rate'];
                $items[] = [
                    'item_type' => 'Jasa',
                    'description' => 'Lipat'.$suffix,
                    'qty' => $foldLine['qty'],
                    'unit' => 'lembar',
                    'unit_price' => $tarifLipat,
                    'subtotal' => $lineSubtotal($foldLine['total']),
                    'folds' => null,
                    'calc_mode' => 'unit',
                    'components_json' => [],
                    'fixed_cost' => 0,
                    'formula_text' => $fmt($oplah).' lembar · lipat '.$lipatFaktor.' × Rp '.$fmt($tarifLipat).' · kena '.$fmt($kena).' lembar',
                ];
            }
            if ($components !== null) {
                $cutLine = $quoteLines->get('Potong '.$num);
                if ($cutLine) {
                    $items[] = [
                        'item_type' => 'Jasa',
                        'description' => 'Potong'.$suffix,
                        'qty' => $cutLine['qty'],
                        'unit' => 'kg',
                        'unit_price' => $cutLine['rate'],
                        'subtotal' => $cutLine['total'],
                        'folds' => null,
                        'calc_mode' => 'unit',
                        'components_json' => [],
                        'fixed_cost' => 0,
                        'formula_text' => $fmt($cutLine['qty']).' kg × Rp '.$fmt($cutLine['rate']).'/kg',
                    ];
                }
                $componentRates = array_pad($componentRates, count($items), (float) ($components[$i]['persen'] ?? 0));
            }
        }

        $fixedFoldLine = $quoteLines->get('Biaya tetap lipat');
        if ($fixedFoldLine) {
            $componentRates[count($items)] = (float) ($components[0]['persen'] ?? 0);
            $items[] = [
                'item_type' => 'Jasa',
                'description' => 'Biaya tetap lipat',
                'qty' => 1.0,
                'unit' => 'paket',
                'unit_price' => $fixedFoldLine['rate'],
                'subtotal' => (int) round($fixedFoldLine['total']),
                'folds' => null,
                'calc_mode' => 'direct',
                'components_json' => [],
                'fixed_cost' => 0,
                'formula_text' => 'sekali per penawaran',
            ];
        }

        $berat = $v('berat');
        $potong = $v('potong');
        if ($components === null && $berat > 0 && $potong > 0) {
            $sub = (int) round($berat * $potong);
            $items[] = [
                'item_type' => 'Jasa',
                'description' => 'Potong',
                'qty' => $berat,
                'unit' => 'kg',
                'unit_price' => $potong,
                'subtotal' => $sub,
                'folds' => null,
                'calc_mode' => 'unit',
                'components_json' => [],
                'fixed_cost' => 0,
                'formula_text' => $fmt($berat).' kg × Rp '.$fmt($potong).'/kg',
            ];
        }

        foreach (($payload['extra'] ?? []) as $extra) {
            if (! is_array($extra)) {
                continue;
            }
            $eQty = (float) ($extra['qty'] ?? 0);
            $eRate = (float) ($extra['harga'] ?? 0);
            if ($eQty > 0 && $eRate > 0) {
                $sub = $lineSubtotal($eQty * $eRate);
                $items[] = [
                    'item_type' => 'Lain',
                    'description' => trim((string) ($extra['nama'] ?? '')) ?: 'Biaya tambahan',
                    'qty' => $eQty,
                    'unit' => '',
                    'unit_price' => $eRate,
                    'subtotal' => $sub,
                    'folds' => null,
                    'calc_mode' => 'unit',
                    'components_json' => [],
                    'fixed_cost' => 0,
                    'formula_text' => '',
                ];
            }
        }

        // Absorb margin into priced lines so Margin is never exposed as a separate line to customer
        if ($components !== null) {
            // Round the running total so fractional lines add up to the quoted rupiah amount.
            $running = 0.0;
            $rounded = 0;
            foreach ($items as $idx => &$item) {
                $rate = $componentRates[$idx] ?? 0;
                $amount = $item['subtotal'];
                $running += $amount + $amount * $rate / 100;
                $next = (int) round($running);
                $item['subtotal'] = $next - $rounded;
                $rounded = $next;
                if ($amount > 0) {
                    $chargeQty = round($item['qty'], 2) * ($item['folds'] ?? 1);
                    $unitPrice = $chargeQty > 0 ? round(($amount + $amount * $rate / 100) / $chargeQty, 2) : 0;
                    if ((int) round($chargeQty * $unitPrice) !== $item['subtotal'] || ($item['item_type'] === 'Druk' && $item['subtotal'] === 0)) {
                        $item['item_type'] = 'Jasa';
                        $item['qty'] = 1;
                        $item['unit'] = 'paket';
                        $item['unit_price'] = $item['subtotal'];
                        $item['folds'] = null;
                        $item['calc_mode'] = 'direct';
                        $item['formula_text'] = '';
                    } elseif ($rate > 0 || round($item['unit_price'], 2) !== $unitPrice) {
                        $item['unit_price'] = $unitPrice;
                        $item['formula_text'] = '';
                    }
                }
            }
            unset($item);
            $rawDiscount = max(0, $rounded - (int) round($result['total']));
        } elseif ($gain > 0 && $biaya > 0) {
            $factor = 1 + ($gain / $biaya);
            $scaledSum = 0;
            $largestIdx = null;
            $largestSub = -1;

            foreach ($items as $idx => $item) {
                if ((int) $item['subtotal'] <= 0) {
                    continue;
                }
                $newSub = (int) round($item['subtotal'] * $factor);
                $newPrice = $item['qty'] > 0 ? round($newSub / $item['qty'], 2) : (float) $newSub;
                $items[$idx]['subtotal'] = $newSub;
                $items[$idx]['unit_price'] = $newPrice;
                $items[$idx]['formula_text'] = '';
                $scaledSum += $newSub;
                if ($newSub > $largestSub) {
                    $largestSub = $newSub;
                    $largestIdx = $idx;
                }
            }

            if ($largestIdx !== null && $scaledSum !== $targetSubtotal) {
                $diff = $targetSubtotal - $scaledSum;
                $items[$largestIdx]['subtotal'] += $diff;
                if ($items[$largestIdx]['qty'] > 0) {
                    $items[$largestIdx]['unit_price'] = round($items[$largestIdx]['subtotal'] / $items[$largestIdx]['qty'], 2);
                }
            }
        }

        $subtotal = 0;
        foreach ($items as $idx => $item) {
            $items[$idx]['line_no'] = $idx + 1;
            $subtotal += (int) $item['subtotal'];
        }

        return [
            'items' => $items,
            'subtotal' => $subtotal,
            'discount' => min($rawDiscount, $subtotal),
            'material_cost' => $biaya,
            'calculation_json' => null,
        ];
    }
}
