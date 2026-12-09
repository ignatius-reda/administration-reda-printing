<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Paper;
use App\Models\Quote;
use App\Models\RatePreset;
use App\Services\OrderCalculationService;
use App\Services\QuoteCalculatorService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CalculatorController extends Controller
{
    public function __construct(
        private readonly QuoteCalculatorService $calculator,
        private readonly OrderCalculationService $orders,
    ) {}

    public function index(): Response
    {
        return Inertia::render('calculator/index', [
            'quotes' => Quote::query()->orderByDesc('id')->get(),
            'presets' => RatePreset::query()->orderByDesc('is_default')->orderBy('name')->get(),
            'papers' => Paper::query()->orderBy('name')->get(),
        ]);
    }

    public function storeQuote(Request $request): RedirectResponse
    {
        $this->saveQuote($request, null);

        return back()->with('success', 'Penawaran berhasil dihitung dan disimpan.');
    }

    public function updateQuote(Request $request, Quote $quote): RedirectResponse
    {
        $this->saveQuote($request, $quote);

        return back()->with('success', 'Penawaran berhasil diperbarui.');
    }

    private function saveQuote(Request $request, ?Quote $quote): Quote
    {
        $data = $request->validate([
            'mode' => ['required', 'in:lengkap,ongkos'],
            'nama' => ['required', 'string', 'max:200'],
            'pelanggan' => ['nullable', 'string', 'max:150'],
            'telepon' => ['nullable', 'string', 'max:40'],
            'satuan' => ['required', 'string', 'max:30'],
            'oplah' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'persen' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'],
            'diskon' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'],
            'bulat' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'fields' => ['nullable', 'array', 'max:50'],
            'fields.*' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'],
            'isi' => ['nullable', 'array:panjang,lebar,gsm,harga'],
            'isi.*' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'],
            'cover' => ['nullable', 'array:panjang,lebar,gsm,harga'],
            'cover.*' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'],
            'plats' => ['nullable', 'array', 'list', 'max:100'],
            'plats.*' => ['required', 'array:oplah,plat,set,harga,cetak,lipat,tarif,owner'],
            'plats.*.oplah' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'plats.*.plat' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
            'plats.*.set' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
            'plats.*.harga' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'],
            'plats.*.cetak' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'],
            'plats.*.lipat' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
            'plats.*.tarif' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'],
            'plats.*.owner' => ['nullable', 'in:reda,customer'],
            'extra' => ['nullable', 'array', 'list', 'max:100'],
            'extra.*' => ['required', 'array:nama,qty,harga'],
            'extra.*.nama' => ['nullable', 'string', 'max:200'],
            'extra.*.qty' => ['required', 'numeric', 'min:0', 'max:1000000000'],
            'extra.*.harga' => ['required', 'numeric', 'min:0', 'max:1000000000000'],
        ]);

        $result = $this->calculator->calculate($data);
        if ($result['qty'] < 1 || $result['qty'] > 1e9 || $result['total'] <= 0) {
            throw ValidationException::withMessages(['oplah' => 'Lengkapi oplah dan komponen biaya penawaran.']);
        }

        $attrs = [
            'mode' => $data['mode'],
            'job_name' => $data['nama'],
            'customer_name' => $data['pelanggan'] ?? null,
            'phone' => $data['telepon'] ?? null,
            'unit' => $data['satuan'],
            'oplah' => (int) round($result['qty']),
            'payload_json' => $data,
            'result_json' => $result,
            'total_cost' => (int) round($result['biaya']),
            'total_price' => (int) round($result['total']),
            'unit_price' => round($result['unit'], 2),
        ];

        if ($quote) {
            $quote->update($attrs);

            return $quote;
        }

        return Quote::create($attrs);
    }

    public function destroyQuote(Quote $quote): RedirectResponse
    {
        $quote->delete();

        return back()->with('success', 'Penawaran dihapus.');
    }

    public function convertToSpk(Quote $quote): RedirectResponse
    {
        $order = DB::transaction(function () use ($quote) {
            $jobNo = $this->orders->nextJobNumber();
            $customer = $this->orders->upsertCustomer(
                $quote->customer_name ?: 'Customer Penawaran',
                $quote->phone,
                null,
            );

            $order = Order::create([
                'job_no' => $jobNo,
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'customer_phone' => $quote->phone ?? '',
                'segment' => $quote->mode === 'lengkap' ? 'real' : 'broker',
                'title' => $quote->job_name,
                'order_type' => 'Buku',
                'entry_date' => Carbon::now('Asia/Jakarta')->toDateString(),
                'priority' => 'Biasa',
                'production_status' => 'Baru',
                'quantity_count' => $quote->oplah,
                'quantity_unit' => $quote->unit ?: 'buku',
            ]);

            $order->details()->create([
                'line_no' => 1,
                'print_type' => 'Buku',
                'title' => $quote->job_name,
                'quantity' => $quote->oplah,
                'notes' => 'Dibuat dari Penawaran #'.$quote->id.' (estimasi Rp '.number_format((int) $quote->total_price, 0, ',', '.').')',
            ]);

            return $order;
        });

        return redirect()
            ->route('spk.edit', ['order' => $order->id])
            ->with('success', "SPK {$order->job_no} dibuat dari penawaran.");
    }

    public function storePreset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'mode' => ['required', 'in:lengkap,ongkos'],
            'is_default' => ['nullable', 'boolean'],
            'config_json' => ['required', 'array:fields,persen,bulat'],
            'config_json.fields' => ['sometimes', 'array', 'max:50'],
            'config_json.fields.*' => ['numeric', 'min:0', 'max:1000000000000'],
            'config_json.persen' => ['sometimes', 'numeric', 'min:0', 'max:1000000000000'],
            'config_json.bulat' => ['sometimes', 'integer', 'min:0', 'max:1000000000000'],
        ]);

        DB::transaction(function () use ($data) {
            $isDefault = (bool) ($data['is_default'] ?? false);
            if ($isDefault) {
                RatePreset::query()->where('mode', $data['mode'])->update(['is_default' => false]);
            }
            RatePreset::create([
                'name' => $data['name'],
                'mode' => $data['mode'],
                'is_default' => $isDefault,
                'config_json' => $data['config_json'],
            ]);
        });

        return back()->with('success', 'Preset tarif berhasil disimpan.');
    }

    public function destroyPreset(RatePreset $preset): RedirectResponse
    {
        $preset->delete();

        return back()->with('success', 'Preset tarif dihapus.');
    }

    public function storePaper(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'length_cm' => ['required', 'numeric', 'gt:0', 'max:999999.99'],
            'width_cm' => ['required', 'numeric', 'gt:0', 'max:999999.99'],
            'gsm' => ['required', 'numeric', 'gt:0', 'max:999999.99'],
            'price_per_kg' => ['required', 'integer', 'min:1', 'max:1000000000000'],
        ]);

        Paper::create($data);

        return back()->with('success', 'Kertas ditambahkan ke daftar.');
    }

    public function destroyPaper(Paper $paper): RedirectResponse
    {
        $paper->delete();

        return back()->with('success', 'Kertas dihapus dari daftar.');
    }
}
