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
    ) {
    }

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
            'oplah' => ['nullable', 'integer', 'min:0'],
            'persen' => ['nullable', 'numeric', 'min:0'],
            'diskon' => ['nullable', 'numeric', 'min:0'],
            'bulat' => ['nullable', 'integer', 'min:0'],
            'fields' => ['nullable', 'array'],
            'isi' => ['nullable', 'array'],
            'cover' => ['nullable', 'array'],
            'plats' => ['nullable', 'array'],
            'extra' => ['nullable', 'array'],
        ]);

        $result = $this->calculator->calculate($data);
        if ($result['qty'] <= 0 || $result['total'] <= 0) {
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
            $customer = $this->orders->upsertCustomer(
                $quote->customer_name ?: 'Customer Penawaran',
                $quote->phone,
                null,
            );

            $order = Order::create([
                'job_no' => $this->orders->nextJobNumber(),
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
            'config_json' => ['required', 'array'],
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
            'length_cm' => ['required', 'numeric', 'gt:0'],
            'width_cm' => ['required', 'numeric', 'gt:0'],
            'gsm' => ['required', 'numeric', 'gt:0'],
            'price_per_kg' => ['required', 'integer', 'min:1'],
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
