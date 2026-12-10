<?php

namespace App\Http\Controllers;

use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\FinanceAccount;
use App\Models\OptionList;
use App\Models\Order;
use App\Models\Payment;
use App\Services\FinanceService;
use App\Services\OrderCalculationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderCalculationService $calc,
        private readonly FinanceService $finance,
    ) {}

    public function index(Request $request): Response
    {
        $request->validate(['q' => ['nullable', 'string', 'max:200']]);
        $segment = in_array($request->query('segment'), ['broker', 'real'], true)
            ? $request->query('segment')
            : 'broker';
        $filter = in_array($request->query('filter'), ['aktif', 'telat', 'belum', 'semua'], true)
            ? $request->query('filter')
            : 'aktif';
        $search = trim((string) $request->query('q', ''));
        $todayIso = Carbon::now('Asia/Jakarta')->toDateString();

        $orders = Order::query()
            ->withCount('details')
            ->where('segment', $segment)
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($sub) use ($like) {
                    $sub->where('job_no', 'like', $like)
                        ->orWhere('customer_name', 'like', $like)
                        ->orWhere('title', 'like', $like);
                });
            })
            ->orderByDesc('id')
            ->get()
            ->filter(function (Order $order) use ($filter, $todayIso) {
                $deadline = $order->deadline?->toDateString() ?? '';
                $isLate = $deadline !== '' && $deadline < $todayIso && ! in_array($order->production_status, ['Siap Diambil', 'Selesai', 'Batal'], true);
                $isActive = $order->production_status !== 'Batal' && ! ($order->production_status === 'Selesai' && $order->remaining <= 0);

                return match ($filter) {
                    'aktif' => $isActive,
                    'telat' => $isLate,
                    'belum' => $order->production_status !== 'Batal' && $order->remaining > 0,
                    default => true,
                };
            })
            ->values()
            ->map(function (Order $order) use ($todayIso) {
                $deadline = $order->deadline?->toDateString() ?? '';

                return [
                    'id' => $order->id,
                    'job_no' => $order->job_no,
                    'segment' => $order->segment,
                    'customer_name' => $order->customer_name,
                    'customer_phone' => $order->customer_phone ?? '',
                    'title' => $order->title,
                    'order_type' => $order->order_type,
                    'deadline_iso' => $deadline,
                    'due_date_iso' => $order->due_date?->toDateString() ?? '',
                    'print_completed_iso' => $order->print_completed_date?->toDateString() ?? '',
                    'production_status' => $order->production_status,
                    'total' => (int) $order->total,
                    'paid' => (int) $order->paid,
                    'remaining' => (int) $order->remaining,
                    'margin' => (int) $order->margin,
                    'has_spk' => (int) $order->details_count > 0,
                    'has_invoice' => $order->total > 0 || $order->invoice_date !== null,
                    'is_late' => $deadline !== '' && $deadline < $todayIso && ! in_array($order->production_status, ['Siap Diambil', 'Selesai', 'Batal'], true),
                ];
            });

        return Inertia::render('jobs/index', [
            'segment' => $segment,
            'filter' => $filter,
            'search' => $search,
            'todayIso' => $todayIso,
            'orders' => $orders,
            'statuses' => OptionList::query()->where('category', 'Status_Produksi')->where('is_active', true)->orderBy('sort_order')->pluck('label')->values(),
            'accounts' => FinanceAccount::query()->where('is_active', true)->orderBy('id')->get(['id', 'code', 'name']),
        ]);
    }

    public function spkForm(Request $request, ?Order $order = null): Response
    {
        $segment = $order
            ? $order->segment
            : (in_array($request->query('segment'), ['broker', 'real'], true) ? $request->query('segment') : 'broker');

        $order?->load(['details', 'customer']);

        $jobOptions = Order::query()
            ->where('segment', $segment)
            ->where('production_status', '!=', 'Batal')
            ->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'job_no', 'customer_name', 'title']);

        $lists = OptionList::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->groupBy('category')
            ->map(fn ($items) => $items->pluck('label')->values());

        return Inertia::render('spk/form', [
            'segment' => $segment,
            'order' => $order ? [
                'id' => $order->id,
                'job_no' => $order->job_no,
                'segment' => $order->segment,
                'customer_name' => $order->customer_name,
                'customer_phone' => $order->customer_phone ?? '',
                'customer_address' => $order->customer?->address ?? '',
                'title' => $order->title,
                'order_type' => $order->order_type,
                'deadline' => $order->deadline?->toDateString() ?? '',
                'priority' => $order->priority,
                'received_by' => $order->received_by ?? '',
                'details' => $order->details->map(fn ($d) => [
                    'print_type' => $d->print_type,
                    'title' => $d->title ?? '',
                    'paper_size' => $d->paper_size ?? '',
                    'paper_type' => $d->paper_type ?? '',
                    'quantity' => $d->quantity !== null ? (string) $d->quantity : '',
                    'color' => $d->color ?? '',
                    'banner_material' => $d->banner_material ?? '',
                    'length_m' => $d->length_m !== null ? (string) $d->length_m : '',
                    'width_m' => $d->width_m !== null ? (string) $d->width_m : '',
                    'finishing' => $d->finishing ?? '',
                    'machine' => $d->machine ?? '',
                    'druk' => $d->druk ?? '',
                    'notes' => $d->notes ?? '',
                ])->values(),
            ] : null,
            'jobOptions' => $jobOptions,
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'phone', 'address']),
            'lists' => $lists,
        ]);
    }

    public function storeSpk(Request $request): RedirectResponse
    {
        $order = $this->persistSpk($request, null);

        return redirect()
            ->route('spk.edit', ['order' => $order->id])
            ->with('success', "SPK {$order->job_no} berhasil dibuat.");
    }

    public function updateSpk(Request $request, Order $order): RedirectResponse
    {
        $order = $this->persistSpk($request, $order);

        return redirect()
            ->route('spk.edit', ['order' => $order->id])
            ->with('success', "SPK {$order->job_no} berhasil diperbarui.");
    }

    private function persistSpk(Request $request, ?Order $existing): Order
    {
        $data = $request->validate([
            'segment' => ['required', 'in:broker,real'],
            'customer_name' => ['required', 'string', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:40'],
            'customer_address' => ['nullable', 'string', 'max:500'],
            'title' => ['required', 'string', 'max:200'],
            'order_type' => ['nullable', 'string', 'max:60'],
            'deadline' => ['nullable', 'date'],
            'priority' => ['required', 'string', 'max:30'],
            'received_by' => ['nullable', 'string', 'max:100'],
            'details' => ['required', 'array', 'min:1', 'max:50'],
            'details.*.print_type' => ['required', 'string', 'max:60'],
            'details.*.title' => ['nullable', 'string', 'max:200'],
            'details.*.paper_size' => ['nullable', 'string', 'max:100'],
            'details.*.paper_type' => ['nullable', 'string', 'max:100'],
            'details.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'details.*.color' => ['nullable', 'string', 'max:80'],
            'details.*.banner_material' => ['nullable', 'string', 'max:80'],
            'details.*.length_m' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'details.*.width_m' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'details.*.finishing' => ['nullable', 'string', 'max:150'],
            'details.*.machine' => ['nullable', 'string', 'max:120'],
            'details.*.druk' => ['nullable', 'string', 'max:120'],
            'details.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        if ($existing && $existing->segment !== $data['segment']) {
            throw ValidationException::withMessages(['segment' => 'Segmen job tersimpan tidak boleh berubah.']);
        }

        return DB::transaction(function () use ($data, $existing) {
            $jobNo = $existing ? $existing->job_no : $this->calc->nextJobNumber();
            $customer = $this->calc->upsertCustomer(
                $data['customer_name'],
                $data['customer_phone'] ?? null,
                $data['customer_address'] ?? null,
            );

            $types = collect($data['details'])->pluck('print_type')->unique()->values();
            $orderType = $types->count() > 1 ? 'Campuran' : ($types->first() ?: ($data['order_type'] ?? 'Lainnya'));

            if ($existing) {
                $existing->update([
                    'customer_id' => $customer->id,
                    'customer_name' => $customer->name,
                    'customer_phone' => $data['customer_phone'] ?? '',
                    'title' => $data['title'],
                    'order_type' => $orderType,
                    'deadline' => ! empty($data['deadline']) ? $data['deadline'] : null,
                    'priority' => $data['priority'],
                    'received_by' => $data['received_by'] ?? null,
                ]);
                $order = $existing;
                $order->details()->delete();
            } else {
                $order = Order::create([
                    'job_no' => $jobNo,
                    'customer_id' => $customer->id,
                    'customer_name' => $customer->name,
                    'customer_phone' => $data['customer_phone'] ?? '',
                    'segment' => $data['segment'],
                    'title' => $data['title'],
                    'order_type' => $orderType,
                    'entry_date' => Carbon::now('Asia/Jakarta')->toDateString(),
                    'deadline' => ! empty($data['deadline']) ? $data['deadline'] : null,
                    'priority' => $data['priority'],
                    'received_by' => $data['received_by'] ?? null,
                    'production_status' => 'Baru',
                ]);
            }

            foreach ($data['details'] as $idx => $row) {
                $order->details()->create([
                    'line_no' => $idx + 1,
                    'print_type' => $row['print_type'],
                    'title' => $row['title'] ?? null,
                    'paper_size' => $row['paper_size'] ?? null,
                    'paper_type' => $row['paper_type'] ?? null,
                    'quantity' => ($row['quantity'] ?? '') !== '' ? (float) $row['quantity'] : null,
                    'color' => $row['color'] ?? null,
                    'banner_material' => $row['banner_material'] ?? null,
                    'length_m' => ($row['length_m'] ?? '') !== '' ? (float) $row['length_m'] : null,
                    'width_m' => ($row['width_m'] ?? '') !== '' ? (float) $row['width_m'] : null,
                    'finishing' => $row['finishing'] ?? null,
                    'machine' => $row['machine'] ?? null,
                    'druk' => $row['druk'] ?? null,
                    'notes' => $row['notes'] ?? null,
                ]);
            }

            return $order;
        });
    }

    public function invoiceForm(Request $request, ?Order $order = null): Response
    {
        $segment = $order
            ? $order->segment
            : (in_array($request->query('segment'), ['broker', 'real'], true) ? $request->query('segment') : 'broker');

        $order?->load(['invoiceItems', 'customer']);
        $today = Carbon::now('Asia/Jakarta');

        $jobOptions = Order::query()
            ->where('segment', $segment)
            ->where('production_status', '!=', 'Batal')
            ->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'job_no', 'customer_name', 'title']);

        return Inertia::render('invoices/form', [
            'segment' => $segment,
            'todayIso' => $today->toDateString(),
            'isCreating' => ! $order && $request->boolean('new'),
            'jobOptions' => $jobOptions,
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'phone']),
            'accounts' => FinanceAccount::query()->where('is_active', true)->orderBy('id')->get(['id', 'code', 'name']),
            'order' => $order ? [
                'id' => $order->id,
                'job_no' => $order->job_no,
                'segment' => $order->segment,
                'customer_name' => $order->customer_name,
                'title' => $order->title,
                'deadline' => $order->deadline?->toDateString() ?? '',
                'due_date' => $order->due_date?->toDateString() ?? '',
                'print_completed_date' => $order->print_completed_date?->toDateString() ?? '',
                'quantity_count' => $order->quantity_count,
                'quantity_unit' => $order->quantity_unit ?: 'buku',
                'extra_cost' => (int) $order->extra_cost,
                'discount' => (int) $order->discount,
                'ppn_percent' => (float) $order->ppn_percent,
                'total' => (int) $order->total,
                'paid' => (int) $order->paid,
                'remaining' => (int) $order->remaining,
                'material_cost' => (int) $order->material_cost,
                'other_cost' => (int) $order->other_cost,
                'calculation_json' => $order->calculation_json,
                'items' => $order->invoiceItems->map(fn ($it) => [
                    'item_type' => $it->item_type,
                    'description' => $it->description,
                    'qty' => (float) $it->qty,
                    'unit' => $it->unit ?? '',
                    'unit_price' => (float) $it->unit_price,
                    'folds' => $it->folds ?? 1,
                    'calc_mode' => $it->calc_mode,
                    'components_json' => $it->components_json ?? [],
                    'fixed_cost' => (int) $it->fixed_cost,
                ])->values(),
            ] : null,
        ]);
    }

    public function storeInvoice(Request $request): RedirectResponse
    {
        $segment = in_array($request->input('segment'), ['broker', 'real'], true)
            ? (string) $request->input('segment')
            : 'broker';

        $data = $this->validateInvoiceRequest($request, $segment, [
            'segment' => ['required', 'in:broker,real'],
            'customer_name' => ['required', 'string', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:40'],
            'title' => ['required', 'string', 'max:200'],
            'invoice_date' => ['nullable', 'date'],
        ]);

        $order = DB::transaction(function () use ($data, $segment, $request) {
            $customer = $this->calc->upsertCustomer(
                $data['customer_name'],
                $data['customer_phone'] ?? null,
                null,
            );
            $invoiceDate = ! empty($data['invoice_date'])
                ? $data['invoice_date']
                : Carbon::now('Asia/Jakarta')->toDateString();

            $order = Order::create([
                'job_no' => $this->calc->nextJobNumber(),
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'customer_phone' => $customer->phone,
                'segment' => $segment,
                'title' => trim($data['title']),
                'order_type' => 'Lainnya',
                'entry_date' => $invoiceDate,
                'deadline' => null,
                'priority' => 'Biasa',
                'production_status' => 'Baru',
                'invoice_date' => $invoiceDate,
            ]);

            $this->persistInvoiceData($order, $data, $request);

            return $order->fresh();
        });

        return redirect()
            ->route('invoices.edit', ['order' => $order->id])
            ->with('success', "Invoice {$order->job_no} berhasil dibuat.");
    }

    public function updateInvoice(Request $request, Order $order): RedirectResponse
    {
        $data = $this->validateInvoiceRequest($request, $order->segment);

        DB::transaction(function () use ($order, $data, $request) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $this->persistInvoiceData($locked, $data, $request);
        });

        return redirect()
            ->route('invoices.edit', ['order' => $order->id])
            ->with('success', "Invoice {$order->job_no} berhasil disimpan.");
    }

    private function validateInvoiceRequest(Request $request, string $segment, array $extraRules = []): array
    {
        if ($request->integer('dp_amount') > 0 && $request->input('payment_date') === null) {
            $request->merge(['payment_date' => Carbon::now('Asia/Jakarta')->toDateString()]);
        }

        $data = $request->validate(array_merge($extraRules, [
            'quantity_count' => ['nullable', 'integer', 'min:1', 'max:1000000000'],
            'quantity_unit' => ['nullable', 'string', 'max:30'],
            'due_date' => ['nullable', 'date'],
            'print_completed_date' => ['nullable', 'date'],
            'extra_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'discount' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'ppn_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'material_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'other_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'calculation' => [Rule::excludeIf($segment !== 'real'), 'required', 'array:rows,mode,nilai'],
            'calculation.rows' => ['sometimes', 'required', 'array', 'list', 'min:1', 'max:100'],
            'calculation.rows.*' => ['required', 'array:nama,satuan,qty,harga'],
            'calculation.rows.*.nama' => ['required', 'string', 'max:255'],
            'calculation.rows.*.satuan' => ['nullable', 'string', 'max:30'],
            'calculation.rows.*.qty' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'calculation.rows.*.harga' => ['required', 'numeric', 'min:0', 'max:1000000000000'],
            'calculation.mode' => ['sometimes', 'required', 'in:persen,rupiah'],
            'calculation.nilai' => ['sometimes', 'required', 'numeric', 'min:0', 'max:1000000000000'],
            'items' => [Rule::excludeIf($segment === 'real'), 'required', 'array', 'list', 'min:1', 'max:100'],
            'items.*' => ['required', 'array:item_type,description,qty,unit,unit_price,folds,calc_mode,components_json,fixed_cost'],
            'items.*.item_type' => ['nullable', 'string', 'max:30'],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.qty' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'items.*.unit' => ['nullable', 'string', 'max:30'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'],
            'items.*.folds' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'items.*.calc_mode' => ['nullable', 'in:unit,sum,fixed,direct'],
            'items.*.fixed_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'items.*.components_json' => ['nullable', 'array', 'list', 'max:20'],
            'items.*.components_json.*' => ['required', 'array:name,value'],
            'items.*.components_json.*.name' => ['required', 'string', 'max:50'],
            'items.*.components_json.*.value' => ['required', 'numeric', 'min:0', 'max:1000000000000'],
            'dp_amount' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'payment_account_id' => ['nullable', 'exists:finance_accounts,id'],
            'payment_date' => ['nullable', ...$this->finance->ledgerDateRules()],
            'payment_request_id' => ['nullable', 'string', 'max:100'],
            'confirm_duplicate' => ['nullable', 'boolean'],
        ]));

        $dpAmount = (int) ($data['dp_amount'] ?? 0);
        if ($dpAmount > 0 && empty($data['payment_account_id'])) {
            throw ValidationException::withMessages(['payment_account_id' => 'Pilih kas/rekening penerima pembayaran DP.']);
        }

        return $data;
    }

    private function persistInvoiceData(Order $order, array $data, Request $request): void
    {
        $unit = trim((string) ($data['quantity_unit'] ?? 'buku')) ?: 'buku';
        $dpAmount = (int) ($data['dp_amount'] ?? 0);
        $produksi = null;
        $rawItems = $data['items'] ?? [];

        if ($order->segment === 'real') {
            $qty = (int) ($data['quantity_count'] ?? 0);
            $produksi = $this->calc->calculateRealProduction($data['calculation'] ?? [], $qty);
            $rawItems = [[
                'item_type' => 'Produk',
                'description' => $order->title,
                'qty' => $qty,
                'unit' => $unit,
                'unit_price' => $produksi['harga'],
                'calc_mode' => 'unit',
            ]];
        }

        $subtotal = 0;
        $preparedItems = [];

        foreach ($rawItems as $row) {
            $type = (string) ($row['item_type'] ?? 'Cetak');
            $manualUnit = trim((string) ($row['unit'] ?? ''));

            if ($type === 'Lipat') {
                $qty = (float) ($row['qty'] ?? 0);
                $folds = max(1, (int) ($row['folds'] ?? 1));
                if ($qty <= 0) {
                    throw ValidationException::withMessages(['items' => 'Jumlah lembar lipat harus positif.']);
                }
                $lipat = $this->calc->calculateLipat($qty, $folds);
                $subtotal += $lipat['total'];
                $preparedItems[] = [
                    'line_no' => count($preparedItems) + 1,
                    'item_type' => 'Lipat',
                    'description' => trim((string) ($row['description'] ?? 'Lipat')) ?: 'Lipat',
                    'qty' => $qty,
                    'unit' => $manualUnit !== '' ? $manualUnit : 'lembar',
                    'unit_price' => $lipat['fix'],
                    'subtotal' => $lipat['total'],
                    'folds' => $folds,
                    'calc_mode' => 'unit',
                    'components_json' => [],
                    'fixed_cost' => 0,
                    'formula_text' => '',
                ];
            } elseif ($type === 'Druk') {
                $desc = trim((string) ($row['description'] ?? ''));
                if ($desc === '') {
                    throw ValidationException::withMessages(['items' => 'Keterangan druk wajib diisi.']);
                }
                $sheets = (float) ($row['qty'] ?? 0);
                $plates = max(1, (int) ($row['folds'] ?? 1));
                $rate = max(0.0, (float) ($row['unit_price'] ?? 0));
                $lineTotal = (int) round($sheets * $plates * $rate);
                if ($sheets <= 0 || $lineTotal <= 0 || $lineTotal > 1_000_000_000_000) {
                    throw ValidationException::withMessages(['items' => 'Isi jumlah lembar, plat, dan tarif druk dengan angka positif.']);
                }
                $subtotal += $lineTotal;
                $preparedItems[] = [
                    'line_no' => count($preparedItems) + 1,
                    'item_type' => 'Druk',
                    'description' => $desc,
                    'qty' => $sheets,
                    'unit' => $manualUnit !== '' ? $manualUnit : 'lembar',
                    'unit_price' => $rate,
                    'subtotal' => $lineTotal,
                    'folds' => $plates,
                    'calc_mode' => 'unit',
                    'components_json' => [],
                    'fixed_cost' => 0,
                    'formula_text' => number_format($sheets, 0, ',', '.').' × '.number_format($plates, 0, ',', '.').' plat × Rp '.number_format($rate, 0, ',', '.'),
                ];
            } else {
                $desc = trim((string) ($row['description'] ?? ''));
                if ($desc === '') {
                    throw ValidationException::withMessages(['items' => 'Keterangan tagihan wajib diisi.']);
                }
                $res = $this->calc->calculateInvoiceItem($row);
                $subtotal += $res['total'];

                $unitLabel = $produksi ? $unit : $manualUnit;
                $formulaText = $res['formula'];
                if ($type === 'Model') {
                    $unitLabel = $manualUnit !== '' ? $manualUnit : 'plat';
                    $formulaText = $res['price'] <= 0
                        ? number_format($res['qty'], 0, ',', '.').' plat · disediakan customer'
                        : number_format($res['qty'], 0, ',', '.').' plat × Rp '.number_format($res['price'], 0, ',', '.');
                } elseif ($type === 'Ongkos Cetak') {
                    $unitLabel = $manualUnit !== '' ? $manualUnit : 'plat';
                    $formulaText = number_format($res['qty'], 0, ',', '.').' plat × Rp '.number_format($res['price'], 0, ',', '.').' (1.000 lembar pertama)';
                }

                $preparedItems[] = [
                    'line_no' => count($preparedItems) + 1,
                    'item_type' => $type,
                    'description' => $desc,
                    'qty' => $res['qty'],
                    'unit' => $unitLabel,
                    'unit_price' => $res['price'],
                    'subtotal' => $res['total'],
                    'folds' => null,
                    'calc_mode' => $res['mode'],
                    'components_json' => $res['components'],
                    'fixed_cost' => $res['fixed'],
                    'formula_text' => $formulaText,
                ];
            }
        }

        if ($preparedItems === []) {
            throw ValidationException::withMessages(['items' => 'Isi minimal satu baris tagihan.']);
        }

        $extra = (int) ($data['extra_cost'] ?? 0);
        $discount = (int) ($data['discount'] ?? 0);
        if ($discount > $subtotal + $extra) {
            throw ValidationException::withMessages(['discount' => 'Diskon tidak boleh melebihi subtotal ditambah biaya tambahan.']);
        }

        $order->invoiceItems()->delete();
        foreach ($preparedItems as $item) {
            $order->invoiceItems()->create($item);
        }

        if ($dpAmount > 0) {
            $this->recordPayment(
                $order,
                $dpAmount,
                (int) $data['payment_account_id'],
                $data['payment_date'],
                'DP',
                'DP / pembayaran dari form invoice',
                $data['payment_request_id'] ?? null,
                (bool) ($data['confirm_duplicate'] ?? false),
                $request->user()?->id,
            );
        }

        $ppn = (float) ($data['ppn_percent'] ?? 0);
        $dpp = ($subtotal + $extra) - $discount;
        $ppnRp = (int) round($dpp * $ppn / 100);
        $total = $dpp + $ppnRp;

        $materialCost = $produksi ? $produksi['biaya'] : (int) ($data['material_cost'] ?? 0);
        $otherCost = $produksi ? 0 : (int) ($data['other_cost'] ?? 0);
        $paid = (int) $order->payments()->where('is_active', true)->sum('amount');

        $order->update([
            'subtotal' => $subtotal,
            'extra_cost' => $extra,
            'discount' => $discount,
            'ppn_percent' => $ppn,
            'total' => $total,
            'paid' => $paid,
            'remaining' => $total - $paid,
            'material_cost' => $materialCost,
            'other_cost' => $otherCost,
            'margin' => $dpp - $materialCost - $otherCost,
            'invoice_date' => $order->invoice_date ?? Carbon::now('Asia/Jakarta')->toDateString(),
            'due_date' => ! empty($data['due_date']) ? $data['due_date'] : null,
            'print_completed_date' => ! empty($data['print_completed_date']) ? $data['print_completed_date'] : null,
            'quantity_count' => $data['quantity_count'] ?? null,
            'quantity_unit' => $unit,
            'calculation_json' => $produksi ? $produksi['kalkulasi'] : $order->calculation_json,
        ]);
    }

    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        $validStatuses = OptionList::query()
            ->where('category', 'Status_Produksi')
            ->where('is_active', true)
            ->pluck('label')
            ->all();

        $data = $request->validate([
            'production_status' => ['required', 'string', 'in:'.implode(',', $validStatuses)],
        ]);

        $order->update(['production_status' => $data['production_status']]);

        return back()->with('success', "Status {$order->job_no} diubah ke {$data['production_status']}.");
    }

    public function storePayment(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000000'],
            'account_id' => ['required', 'exists:finance_accounts,id'],
            'payment_date' => ['required', ...$this->finance->ledgerDateRules()],
            'method' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'request_id' => ['nullable', 'string', 'max:100'],
            'confirm_duplicate' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($order, $data, $request) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $this->recordPayment(
                $order,
                (int) $data['amount'],
                (int) $data['account_id'],
                $data['payment_date'],
                ! empty($data['method']) ? $data['method'] : 'Transfer',
                $data['notes'] ?? '',
                $data['request_id'] ?? null,
                (bool) ($data['confirm_duplicate'] ?? false),
                $request->user()?->id,
            );
            $this->calc->syncOrderPayments($order);
        });

        return back()->with('success', "Pembayaran untuk {$order->job_no} berhasil dicatat.");
    }

    private function recordPayment(
        Order $order,
        int $amount,
        int $accountId,
        string $date,
        string $method,
        string $notes,
        ?string $requestId,
        bool $confirmDuplicate,
        ?int $userId
    ): Payment {
        if ($order->production_status === 'Batal') {
            throw ValidationException::withMessages(['amount' => 'Job sudah dibatalkan.']);
        }

        if ($requestId) {
            $retry = Payment::query()->where('request_id', $requestId)->first();
            if ($retry) {
                return $retry;
            }
        }

        if (! $confirmDuplicate) {
            $duplicate = Payment::query()
                ->where('order_id', $order->id)
                ->where('is_active', true)
                ->whereDate('payment_date', $date)
                ->where('amount', $amount)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'amount' => 'DUPLIKAT_PEMBAYARAN: Pembayaran untuk job, tanggal, dan nominal ini sudah tercatat. Centang konfirmasi pembayaran terpisah jika uang memang diterima dua kali.',
                ]);
            }
        }

        return Payment::create([
            'payment_uuid' => (string) Str::uuid(),
            'order_id' => $order->id,
            'account_id' => $accountId,
            'payment_date' => $date,
            'amount' => $amount,
            'method' => $method,
            'notes' => $notes,
            'request_id' => $requestId,
            'revision' => 1,
            'is_active' => true,
            'last_reason' => 'Pencatatan awal',
            'created_by' => $userId,
        ]);
    }

    public function destroyInvoice(Order $order): RedirectResponse
    {
        DB::transaction(function () use ($order) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $order->invoiceItems()->delete();
            $paid = (int) $order->payments()->where('is_active', true)->sum('amount');
            $order->update([
                'subtotal' => 0,
                'extra_cost' => 0,
                'discount' => 0,
                'ppn_percent' => 0,
                'total' => 0,
                'paid' => $paid,
                'remaining' => 0,
                'material_cost' => 0,
                'other_cost' => 0,
                'margin' => 0,
                'invoice_date' => null,
                'due_date' => null,
                'quantity_count' => null,
                'quantity_unit' => 'buku',
                'calculation_json' => null,
            ]);
        });

        return back()->with('success', "Invoice {$order->job_no} direset. SPK dan riwayat pembayaran tetap aman.");
    }

    public function destroyJob(Order $order): RedirectResponse
    {
        $jobNo = $order->job_no;
        DB::transaction(function () use ($order) {
            $sequence = $this->calc->lockJobSequence();
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($order->payments()->whereDate('payment_date', '>=', $this->finance->startDate())->exists()) {
                throw ValidationException::withMessages([
                    'job' => 'Job memiliki pembayaran dalam buku kas baru. Ubah status menjadi Batal agar riwayat uang tidak terhapus.',
                ]);
            }

            $this->calc->preserveJobNumber($sequence, $order->job_no);
            $order->payments()->delete();
            $order->delete();
        });

        return redirect()->route('jobs.index')->with('success', "Job {$jobNo} berhasil dihapus.");
    }

    public function spkPdf(Order $order): HttpResponse
    {
        $order->load(['details', 'customer', 'invoiceItems']);
        if ($order->details->isEmpty()) {
            abort(422, 'Rincian SPK masih kosong. Isi dulu di halaman SPK.');
        }

        $info = BusinessSetting::query()->pluck('value', 'key')->all();
        $platTotal = $order->invoiceItems->where('item_type', 'Cetak')->sum('qty');

        $pdf = Pdf::loadView('pdf.spk', [
            'order' => $order,
            'info' => $info,
            'platTotal' => $platTotal,
            'logoPath' => public_path('images/reda-logo.jpg'),
        ])->setPaper('a4', 'portrait');

        $filename = 'SPK_'.Str::slug($order->customer_name).'_'.Str::slug($order->job_no).'.pdf';

        return $pdf->stream($filename);
    }

    public function invoicePdf(Order $order): HttpResponse
    {
        $order->load(['invoiceItems', 'customer']);
        if ($order->invoiceItems->isEmpty()) {
            abort(422, 'Rincian tagihan masih kosong. Isi dulu di halaman Invoice.');
        }

        $info = BusinessSetting::query()->pluck('value', 'key')->all();
        $dpp = ((int) $order->subtotal + (int) $order->extra_cost) - (int) $order->discount;
        $ppnRp = (int) round($dpp * (float) $order->ppn_percent / 100);

        $pdf = Pdf::loadView('pdf.invoice', [
            'order' => $order,
            'info' => $info,
            'ppnRp' => $ppnRp,
            'lipatBatas' => OrderCalculationService::LIPAT_BATAS,
            'logoPath' => public_path('images/reda-logo.jpg'),
            'signaturePath' => public_path('images/invoice-signature.png'),
        ])->setPaper('a4', 'portrait');

        $filename = 'INVOICE_'.Str::slug($order->customer_name).'_'.Str::slug($order->job_no).'.pdf';

        return $pdf->stream($filename);
    }
}
