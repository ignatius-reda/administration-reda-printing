<?php

namespace App\Http\Controllers;

use App\Models\BusinessSetting;
use App\Models\InvoiceItem;
use App\Models\Order;
use App\Models\Paper;
use App\Models\Quote;
use App\Models\RatePreset;
use App\Services\OrderCalculationService;
use App\Services\QuoteCalculatorService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
            'ongkos_per_component' => ['sometimes', 'boolean'],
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
            'plats.*' => ['required', 'array:nama,oplah,plat,set,harga,cetak,lipat,tarif,owner,unit_plat,druk,berat,potong,persen,diskon'],
            'plats.*.nama' => ['nullable', 'string', 'max:120'],
            'plats.*.oplah' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'plats.*.plat' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
            'plats.*.set' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
            'plats.*.harga' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'],
            'plats.*.cetak' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'],
            'plats.*.lipat' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
            'plats.*.tarif' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'],
            'plats.*.owner' => ['nullable', 'in:reda,customer'],
            'plats.*.unit_plat' => ['nullable', 'string', 'max:40'],
            'plats.*.druk' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'],
            'plats.*.berat' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
            'plats.*.potong' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'],
            'plats.*.persen' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
            'plats.*.diskon' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
            'extra' => ['nullable', 'array', 'list', 'max:100'],
            'extra.*' => ['required', 'array:nama,qty,harga'],
            'extra.*.nama' => ['nullable', 'string', 'max:200'],
            'extra.*.qty' => ['required', 'numeric', 'min:0', 'max:1000000000'],
            'extra.*.harga' => ['required', 'numeric', 'min:0', 'max:1000000000000'],
        ]);

        if (isset($data['ongkos_per_component'])) {
            $data['ongkos_per_component'] = $data['mode'] === 'ongkos' && $request->boolean('ongkos_per_component');
        }
        $result = $this->calculator->calculate($data);
        $totalForValidation = isset($result['components']) ? $result['biaya'] + $result['gain'] : $result['total'];
        if ($result['qty'] < 1 || $result['qty'] > 1e9 || $totalForValidation <= 0) {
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

    public function convertToInvoice(Quote $quote): RedirectResponse
    {
        $payload = is_array($quote->payload_json) ? $quote->payload_json : [];
        $result = is_array($quote->result_json) ? $quote->result_json : [];
        $built = $this->calculator->buildCustomerInvoiceItems(
            $payload,
            $result,
            $quote->job_name,
            $quote->unit ?: 'buku',
        );

        $order = DB::transaction(function () use ($quote, $built) {
            $today = Carbon::now('Asia/Jakarta');
            $customer = $this->orders->upsertCustomer(
                $quote->customer_name ?: 'Customer Penawaran',
                $quote->phone,
                null,
            );

            $subtotal = $built['subtotal'];
            $discount = $built['discount'];
            $total = max(0, $subtotal - $discount);
            $materialCost = $built['material_cost'];

            $order = Order::create([
                'job_no' => $this->orders->nextJobNumber(),
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'customer_phone' => $customer->phone,
                'segment' => $quote->mode === 'lengkap' ? 'real' : 'broker',
                'title' => $quote->job_name,
                'order_type' => 'Lainnya',
                'entry_date' => $today->toDateString(),
                'deadline' => null,
                'priority' => 'Biasa',
                'production_status' => 'Baru',
                'subtotal' => $subtotal,
                'extra_cost' => 0,
                'discount' => $discount,
                'ppn_percent' => 0,
                'total' => $total,
                'paid' => 0,
                'remaining' => $total,
                'material_cost' => $materialCost,
                'other_cost' => 0,
                'margin' => $total - $materialCost,
                'invoice_date' => $today->toDateString(),
                'due_date' => null,
                'quantity_count' => $quote->oplah,
                'quantity_unit' => $quote->unit ?: 'buku',
                'calculation_json' => $built['calculation_json'],
            ]);

            foreach ($built['items'] as $item) {
                $order->invoiceItems()->create($item);
            }

            return $order;
        });

        return redirect()
            ->route('invoices.edit', ['order' => $order->id])
            ->with('success', "Invoice {$order->job_no} dibuat dari penawaran.");
    }

    public function quotePdf(Quote $quote): HttpResponse
    {
        $payload = is_array($quote->payload_json) ? $quote->payload_json : [];
        $result = is_array($quote->result_json) ? $quote->result_json : [];
        $built = $this->calculator->buildCustomerInvoiceItems(
            $payload,
            $result,
            $quote->job_name,
            $quote->unit ?: 'buku',
        );

        $info = BusinessSetting::query()->pluck('value', 'key')->all();
        $createdAt = $quote->created_at ? $quote->created_at->copy()->timezone('Asia/Jakarta') : Carbon::now('Asia/Jakarta');
        $total = max(0, $built['subtotal'] - $built['discount']);
        $prefix = $quote->mode === 'ongkos' ? 'OC-' : 'PN-';

        $previewOrder = new Order([
            'job_no' => $prefix.$createdAt->format('Ymd').'-'.str_pad((string) $quote->id, 4, '0', STR_PAD_LEFT),
            'customer_name' => $quote->customer_name ?: 'Customer',
            'customer_phone' => $quote->phone ?? '',
            'segment' => $quote->mode === 'lengkap' ? 'real' : 'broker',
            'title' => $quote->job_name,
            'subtotal' => $built['subtotal'],
            'extra_cost' => 0,
            'discount' => $built['discount'],
            'ppn_percent' => 0,
            'total' => $total,
            'paid' => 0,
            'remaining' => $total,
            'invoice_date' => $createdAt->toDateString(),
            'due_date' => null,
            'quantity_count' => $quote->oplah,
            'quantity_unit' => $quote->unit ?: 'buku',
        ]);
        $previewOrder->setRelation(
            'invoiceItems',
            collect($built['items'])->map(fn (array $item) => new InvoiceItem($item)),
        );
        $previewOrder->setRelation('customer', null);

        $pdf = Pdf::loadView('pdf.invoice', [
            'order' => $previewOrder,
            'info' => $info,
            'ppnRp' => 0,
            'lipatBatas' => OrderCalculationService::LIPAT_BATAS,
            'logoPath' => public_path('images/reda-logo.jpg'),
            'signaturePath' => public_path('images/invoice-signature.png'),
        ])->setPaper('a4', 'portrait');

        $filename = 'INVOICE_'.Str::slug($previewOrder->customer_name).'_'.Str::slug($previewOrder->job_no).'.pdf';

        return $pdf->stream($filename);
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
