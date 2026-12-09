<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\FinanceAccount;
use App\Models\FinanceEntry;
use App\Models\Loan;
use App\Models\Order;
use App\Models\Payment;
use App\Services\FinanceService;
use App\Services\OrderCalculationService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceController extends Controller
{
    public function __construct(
        private readonly FinanceService $finance,
        private readonly OrderCalculationService $orders,
    ) {}

    public function index(Request $request): Response
    {
        $request->validate([
            'period' => ['nullable', 'in:today,last,month,custom,week'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $today = Carbon::now('Asia/Jakarta');
        $start = $this->finance->startDate();
        $period = (string) $request->query('period', 'week');

        if ($period === 'today') {
            $from = $today->toDateString();
            $to = $from;
        } elseif ($period === 'last') {
            $from = $today->copy()->startOfWeek(Carbon::MONDAY)->subWeek()->toDateString();
            $to = $today->copy()->startOfWeek(Carbon::MONDAY)->subDay()->toDateString();
        } elseif ($period === 'month') {
            $from = $today->copy()->startOfMonth()->toDateString();
            $to = $today->toDateString();
        } elseif ($period === 'custom' && $request->query('from') && $request->query('to')) {
            $from = (string) $request->query('from');
            $to = (string) $request->query('to');
        } else {
            $period = 'week';
            $from = $today->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
            $to = $today->toDateString();
        }

        if ($from < $start) {
            $from = $start;
        }
        if ($to < $from) {
            $to = $from;
        }

        return Inertia::render('finance/index', [
            'period' => $period,
            'report' => $this->finance->buildReport($from, $to),
        ]);
    }

    public function storeEntry(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'in:CUSTOMER,'.implode(',', FinanceService::ALL_KINDS)],
            'entry_date' => ['required', ...$this->finance->ledgerDateRules()],
            'account_id' => ['required', 'exists:finance_accounts,id'],
            'target_account_id' => ['nullable', 'exists:finance_accounts,id'],
            'order_id' => ['nullable', 'exists:orders,id'],
            'employee_id' => ['nullable', 'exists:employees,id'],
            'loan_id' => ['nullable', 'exists:loans,id'],
            'description' => ['required', 'string', 'max:500'],
            'category' => ['nullable', 'string', 'max:100'],
            'supplier' => ['nullable', 'string', 'max:150'],
            'amount' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'principal' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'interest' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'fee' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'salary_base' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'salary_extra' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'salary_deduction' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'period_from' => ['nullable', 'date'],
            'period_to' => ['nullable', 'date'],
            'next_due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'request_id' => ['nullable', 'string', 'max:100'],
            'confirm_duplicate' => ['nullable', 'boolean'],
            'evidence' => [Rule::prohibitedIf($request->input('kind') === 'CUSTOMER'), 'nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'extensions:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ]);

        $actor = $request->user()?->name ?? 'Admin';
        $reqId = ! empty($data['request_id']) ? $data['request_id'] : (string) Str::uuid();

        if ($data['kind'] === 'CUSTOMER') {
            if (empty($data['order_id'])) {
                throw ValidationException::withMessages(['order_id' => 'Pilih job yang dibayar customer.']);
            }
            $amount = (int) ($data['amount'] ?? 0);
            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Nominal pembayaran harus lebih dari nol.']);
            }

            DB::transaction(function () use ($data, $amount, $reqId, $request) {
                $order = Order::query()->lockForUpdate()->findOrFail($data['order_id']);
                if ($order->production_status === 'Batal') {
                    throw ValidationException::withMessages(['order_id' => 'Job sudah dibatalkan.']);
                }
                if (Payment::query()->where('request_id', $reqId)->exists()) {
                    return;
                }
                if (empty($data['confirm_duplicate'])) {
                    $dup = Payment::query()
                        ->where('order_id', $order->id)
                        ->where('is_active', true)
                        ->whereDate('payment_date', $data['entry_date'])
                        ->where('amount', $amount)
                        ->exists();
                    if ($dup) {
                        throw ValidationException::withMessages(['amount' => 'DUPLIKAT_PEMBAYARAN: Pembayaran dengan job, tanggal, dan nominal sama sudah tercatat.']);
                    }
                }
                Payment::create([
                    'payment_uuid' => (string) Str::uuid(),
                    'order_id' => $order->id,
                    'account_id' => (int) $data['account_id'],
                    'payment_date' => $data['entry_date'],
                    'amount' => $amount,
                    'method' => 'Keuangan',
                    'notes' => $data['notes'] ?? $data['description'],
                    'request_id' => $reqId,
                    'revision' => 1,
                    'is_active' => true,
                    'last_reason' => 'Pencatatan awal',
                    'created_by' => $request->user()?->id,
                ]);
                $this->orders->syncOrderPayments($order);
            });

            return back()->with('success', 'Pembayaran customer berhasil dicatat.');
        }

        if (FinanceEntry::query()->where('request_id', $reqId)->exists()) {
            return back()->with('success', 'Transaksi sudah tercatat sebelumnya.');
        }

        $kind = $data['kind'];
        $amount = (int) ($data['amount'] ?? 0);
        $category = trim((string) ($data['category'] ?? ''));

        if ($kind === 'TRANSFER') {
            if (empty($data['target_account_id']) || (int) $data['target_account_id'] === (int) $data['account_id']) {
                throw ValidationException::withMessages(['target_account_id' => 'Rekening asal dan tujuan transfer harus berbeda.']);
            }
            $category = 'Transfer internal';
        } elseif ($kind === 'SALARY' || $kind === 'BONUS') {
            if (empty($data['employee_id'])) {
                throw ValidationException::withMessages(['employee_id' => 'Pilih karyawan aktif.']);
            }
            if (empty($data['period_from']) || empty($data['period_to']) || $data['period_from'] > $data['period_to']) {
                throw ValidationException::withMessages(['period_from' => 'Isi periode mulai dan selesai dengan benar.']);
            }
            if ($kind === 'SALARY') {
                $amount = (int) ($data['salary_base'] ?? 0) + (int) ($data['salary_extra'] ?? 0) - (int) ($data['salary_deduction'] ?? 0);
                $category = 'Gaji dan upah';
            } else {
                $category = 'Bonus karyawan';
            }
            if (empty($data['confirm_duplicate'])) {
                $dup = FinanceEntry::query()
                    ->where('is_active', true)
                    ->where('kind', $kind)
                    ->where('employee_id', $data['employee_id'])
                    ->whereDate('period_from', $data['period_from'])
                    ->whereDate('period_to', $data['period_to'])
                    ->exists();
                if ($dup) {
                    throw ValidationException::withMessages(['employee_id' => 'DUPLIKAT_GAJI: Karyawan ini sudah menerima pembayaran untuk periode yang sama.']);
                }
            }
        } elseif ($kind === 'LOAN_DRAW' || $kind === 'LOAN_PAY') {
            if (empty($data['loan_id'])) {
                throw ValidationException::withMessages(['loan_id' => 'Pilih pinjaman aktif.']);
            }
            if ($kind === 'LOAN_DRAW') {
                $category = 'Pencairan pinjaman';
            } else {
                $principal = (int) ($data['principal'] ?? 0);
                $interest = (int) ($data['interest'] ?? 0);
                $fee = (int) ($data['fee'] ?? 0);
                $amount = $principal + $interest + $fee;
                $category = 'Cicilan pinjaman';
            }
        }

        if ($amount <= 0 || $amount > 1e12) {
            throw ValidationException::withMessages(['amount' => 'Nominal transaksi harus positif dan maksimal 1 triliun.']);
        }

        $evidencePath = $request->hasFile('evidence')
            ? $request->file('evidence')->store('finance-evidence', 'local')
            : null;

        try {
            DB::transaction(function () use ($data, $kind, $amount, $category, $evidencePath, $reqId, $actor) {
                if (! empty($data['loan_id'])) {
                    // All loan writers lock the parent before reading or changing its ledger.
                    Loan::query()->lockForUpdate()->findOrFail($data['loan_id']);
                }
                if ($kind === 'LOAN_PAY') {
                    $proj = $this->finance->loanProjection((int) $data['loan_id'], [
                        'date' => $data['entry_date'],
                        'kind' => $kind,
                        'amount' => $amount,
                        'principal' => (int) ($data['principal'] ?? 0),
                        'active' => true,
                    ]);
                    if ($proj['min'] < 0) {
                        throw ValidationException::withMessages(['principal' => 'Pembayaran pokok melebihi sisa utang pinjaman.']);
                    }
                }

                $entry = FinanceEntry::create([
                    'entry_uuid' => (string) Str::uuid(),
                    'kind' => $kind,
                    'entry_date' => $data['entry_date'],
                    'account_id' => (int) $data['account_id'],
                    'target_account_id' => ! empty($data['target_account_id']) ? (int) $data['target_account_id'] : null,
                    'order_id' => ! empty($data['order_id']) ? (int) $data['order_id'] : null,
                    'employee_id' => ! empty($data['employee_id']) ? (int) $data['employee_id'] : null,
                    'loan_id' => ! empty($data['loan_id']) ? (int) $data['loan_id'] : null,
                    'description' => $data['description'],
                    'category' => $category ?: 'Lainnya',
                    'supplier' => $data['supplier'] ?? null,
                    'amount' => $amount,
                    'principal' => (int) ($data['principal'] ?? 0),
                    'interest' => (int) ($data['interest'] ?? 0),
                    'fee' => (int) ($data['fee'] ?? 0),
                    'salary_base' => (int) ($data['salary_base'] ?? 0),
                    'salary_extra' => (int) ($data['salary_extra'] ?? 0),
                    'salary_deduction' => (int) ($data['salary_deduction'] ?? 0),
                    'period_from' => $data['period_from'] ?? null,
                    'period_to' => $data['period_to'] ?? null,
                    'next_due_date' => $data['next_due_date'] ?? null,
                    'evidence_path' => $evidencePath,
                    'notes' => $data['notes'] ?? null,
                    'is_active' => true,
                    'revision' => 1,
                    'request_id' => $reqId,
                    'last_reason' => 'Pencatatan awal',
                    'actor_name' => $actor,
                ]);

                if ($kind === 'LOAN_PAY' && ! empty($data['next_due_date'])) {
                    Loan::query()->where('id', $data['loan_id'])->update(['next_due_date' => $data['next_due_date']]);
                }

                DB::table('finance_entry_revisions')->insert([
                    'finance_entry_id' => $entry->id,
                    'revision' => 1,
                    'request_id' => $reqId,
                    'snapshot_json' => json_encode($entry->toArray()),
                    'reason' => 'Pencatatan awal',
                    'actor_name' => $actor,
                    'created_at' => now(),
                ]);
            });
        } catch (\Throwable $exception) {
            if ($evidencePath !== null) {
                Storage::disk('local')->delete($evidencePath);
            }
            throw $exception;
        }

        return back()->with('success', 'Transaksi keuangan berhasil dicatat.');
    }

    public function downloadEvidence(FinanceEntry $entry): StreamedResponse
    {
        $path = $entry->evidence_path;
        abort_unless(is_string($path) && preg_match('/\Afinance-evidence\/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp|pdf)\z/', $path), 404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, 'bukti-'.$entry->id.'.'.pathinfo($path, PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function cancelEntry(Request $request, FinanceEntry $entry): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $actor = $request->user()?->name ?? 'Admin';
        DB::transaction(function () use ($entry, $data, $actor) {
            $loanId = $entry->loan_id;
            if ($loanId) {
                Loan::query()->lockForUpdate()->findOrFail($loanId);
            }
            $entry = FinanceEntry::query()->lockForUpdate()->findOrFail($entry->id);
            if ($entry->loan_id !== $loanId) {
                throw ValidationException::withMessages(['reason' => 'Transaksi berubah. Muat ulang halaman sebelum membatalkan.']);
            }
            if (! $entry->is_active) {
                throw ValidationException::withMessages(['reason' => 'Transaksi sudah dibatalkan sebelumnya.']);
            }
            if ($entry->loan_id) {
                $proj = $this->finance->loanProjection($entry->loan_id, ['id' => $entry->id, 'active' => false]);
                if ($proj['min'] < 0) {
                    throw ValidationException::withMessages(['reason' => 'Pembatalan ini membuat sisa pokok pinjaman menjadi negatif.']);
                }
            }

            $nextRev = (int) $entry->revision + 1;
            $entry->update([
                'is_active' => false,
                'revision' => $nextRev,
                'last_reason' => $data['reason'],
                'actor_name' => $actor,
            ]);

            DB::table('finance_entry_revisions')->insert([
                'finance_entry_id' => $entry->id,
                'revision' => $nextRev,
                'request_id' => (string) Str::uuid(),
                'snapshot_json' => json_encode($entry->fresh()->toArray()),
                'reason' => $data['reason'],
                'actor_name' => $actor,
                'created_at' => now(),
            ]);
        });

        return back()->with('success', 'Transaksi dibatalkan dan dikeluarkan dari saldo.');
    }

    public function cancelPayment(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $actor = $request->user()?->name ?? 'Admin';
        DB::transaction(function () use ($payment, $data, $actor) {
            $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);
            $payment = $order->payments()->lockForUpdate()->findOrFail($payment->id);
            if (! $payment->is_active) {
                throw ValidationException::withMessages(['reason' => 'Pembayaran sudah dihapus dari perhitungan.']);
            }

            $nextRev = (int) $payment->revision + 1;
            $payment->update([
                'is_active' => false,
                'revision' => $nextRev,
                'last_reason' => $data['reason'],
            ]);

            DB::table('payment_revisions')->insert([
                'payment_id' => $payment->id,
                'revision' => $nextRev,
                'request_id' => (string) Str::uuid(),
                'snapshot_json' => json_encode($payment->fresh()->toArray()),
                'reason' => $data['reason'],
                'actor_name' => $actor,
                'created_at' => now(),
            ]);

            $this->orders->syncOrderPayments($order);
        });

        return back()->with('success', 'Pembayaran dibatalkan; saldo & sisa tagihan job sudah dihitung ulang.');
    }

    public function updateAccountBalance(Request $request, FinanceAccount $account): RedirectResponse
    {
        $start = $this->finance->startDate();
        $today = Carbon::now('Asia/Jakarta')->toDateString();

        $data = $request->validate([
            'mode' => ['required', 'in:opening,current'],
            'date' => ['nullable', 'date', 'after_or_equal:'.$start, 'before_or_equal:'.$today],
            'amount' => ['required', 'integer', 'min:0', 'max:1000000000000'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $actor = $request->user()?->name ?? 'Admin';
        $mode = $data['mode'];
        $date = $mode === 'opening' ? $start : (! empty($data['date']) ? $data['date'] : $today);
        $amount = (int) $data['amount'];
        $reason = ! empty($data['reason']) ? $data['reason'] : ($mode === 'opening' ? 'Penetapan saldo awal rekening' : 'Pengecekan saldo nyata');
        DB::transaction(function () use ($account, $mode, $date, $amount, $reason, $actor) {
            $account = FinanceAccount::query()->lockForUpdate()->findOrFail($account->id);
            $net = $this->finance->accountNetUpTo($this->finance->allEvents(), $account->id, $date);
            $before = $account->opening_balance === null ? null : (int) $account->opening_balance + $net;

            if ($mode === 'opening' || $before === null) {
                $opening = $mode === 'opening' ? $amount : ($amount - $net);
                $account->update([
                    'opening_balance' => $opening,
                    'revision' => (int) $account->revision + 1,
                    'last_reason' => $reason,
                    'balance_check_json' => ['date' => $date, 'actual' => $amount, 'net' => $net],
                ]);
            } else {
                $delta = $amount - $before;
                if ($delta === 0) {
                    return;
                }
                $entry = FinanceEntry::create([
                    'entry_uuid' => (string) Str::uuid(),
                    'kind' => 'ADJUST',
                    'entry_date' => $date,
                    'account_id' => $account->id,
                    'description' => 'Update saldo '.$account->name,
                    'category' => 'Penyesuaian saldo',
                    'amount' => abs($delta),
                    'adjust_actual' => $amount,
                    'adjust_before' => $before,
                    'adjust_delta' => $delta,
                    'notes' => $reason,
                    'is_active' => true,
                    'revision' => 1,
                    'request_id' => (string) Str::uuid(),
                    'last_reason' => $reason,
                    'actor_name' => $actor,
                ]);

                DB::table('finance_entry_revisions')->insert([
                    'finance_entry_id' => $entry->id,
                    'revision' => 1,
                    'request_id' => $entry->request_id,
                    'snapshot_json' => json_encode($entry->toArray()),
                    'reason' => $entry->last_reason,
                    'actor_name' => $actor,
                    'created_at' => now(),
                ]);
            }
        });

        return back()->with('success', "Saldo {$account->name} berhasil diperbarui.");
    }

    public function storeMaster(Request $request, string $entity): RedirectResponse
    {
        if ($entity === 'account') {
            $data = $request->validate([
                'name' => ['required', 'string', 'max:150'],
                'opening_balance' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            ]);
            FinanceAccount::create([
                'code' => strtoupper(Str::substr(Str::slug($data['name']), 0, 55)).'-'.strtoupper(Str::random(4)),
                'name' => $data['name'],
                'opening_balance' => $data['opening_balance'] ?? null,
                'is_active' => true,
                'revision' => 1,
                'last_reason' => 'Pencatatan awal',
            ]);
        } elseif ($entity === 'employee') {
            $data = $request->validate([
                'name' => ['required', 'string', 'max:150'],
                'position' => ['nullable', 'string', 'max:100'],
                'base_salary' => ['required', 'integer', 'min:0', 'max:1000000000000'],
            ]);
            Employee::create([
                'name' => $data['name'],
                'position' => $data['position'] ?? '',
                'base_salary' => (int) $data['base_salary'],
                'is_active' => true,
                'revision' => 1,
                'last_reason' => 'Pencatatan awal',
            ]);
        } elseif ($entity === 'loan') {
            $data = $request->validate([
                'name' => ['required', 'string', 'max:150'],
                'lender' => ['required', 'string', 'max:150'],
                'opening_balance' => ['required', 'integer', 'min:0', 'max:1000000000000'],
                'installment' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
                'next_due_date' => ['nullable', 'date'],
                'notes' => ['nullable', 'string', 'max:1000'],
            ]);
            Loan::create([
                'name' => $data['name'],
                'lender' => $data['lender'],
                'opening_balance' => (int) $data['opening_balance'],
                'installment' => (int) ($data['installment'] ?? 0),
                'next_due_date' => ! empty($data['next_due_date']) ? $data['next_due_date'] : null,
                'notes' => $data['notes'] ?? null,
                'is_active' => true,
                'revision' => 1,
                'last_reason' => 'Pencatatan awal',
            ]);
        } else {
            abort(404);
        }

        return back()->with('success', 'Data master keuangan berhasil disimpan.');
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $start = $this->finance->startDate();
        $today = Carbon::now('Asia/Jakarta')->toDateString();
        $from = (string) $request->query('from', $start);
        $to = (string) $request->query('to', $today);
        $report = $this->finance->buildReport($from, $to);

        $filename = "keuangan-reda-printing-{$report['from']}-sd-{$report['to']}.csv";

        return response()->streamDownload(function () use ($report) {
            $csvCell = static function (mixed $value): mixed {
                // Keep risky spreadsheet cells as text; leave actual numeric amounts unchanged.
                if (is_string($value) && preg_match('/\A(?:[\x00-\x20\p{Z}\p{Cf}]*[=+\-@＝＋－＠]|[\t\r\n])/u', $value)) {
                    return "\t".$value;
                }

                return $value;
            };
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Tanggal', 'Jenis', 'Kategori', 'Keterangan', 'Rekening', 'Job', 'Nominal', 'Status', 'Catatan'], escape: '');
            foreach ($report['transactions'] as $tx) {
                fputcsv($out, array_map($csvCell, [
                    $tx['date'],
                    $tx['kind'],
                    $tx['category'],
                    $tx['description'],
                    $tx['account_name'],
                    $tx['job_no'],
                    $tx['amount'],
                    $tx['active'] ? 'Aktif' : 'Dibatalkan',
                    $tx['notes'],
                ]), escape: '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
