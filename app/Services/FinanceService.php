<?php

namespace App\Services;

use App\Models\BusinessSetting;
use App\Models\Employee;
use App\Models\FinanceAccount;
use App\Models\FinanceEntry;
use App\Models\Loan;
use App\Models\OptionList;
use App\Models\Order;
use App\Models\Payment;
use Carbon\Carbon;

class FinanceService
{
    public const INCOMING_KINDS = ['CUSTOMER', 'LOAN_DRAW', 'OTHER_IN'];

    public const ALL_KINDS = [
        'EXPENSE', 'STOCK', 'ASSET', 'SALARY', 'BONUS',
        'LOAN_DRAW', 'LOAN_PAY', 'TRANSFER', 'ADJUST', 'OWNER', 'OTHER_IN',
    ];

    public function startDate(): string
    {
        return BusinessSetting::getValue('Finance_Start_Date', '2026-10-19') ?: '2026-10-19';
    }

    public function ledgerDateRules(): array
    {
        return ['date_format:Y-m-d', 'after_or_equal:'.$this->startDate(), 'before_or_equal:'.Carbon::now('Asia/Jakarta')->toDateString()];
    }

    public function isIncoming(string $kind): bool
    {
        return in_array($kind, self::INCOMING_KINDS, true);
    }

    /**
     * @return array<int, array{account_id: int|null, amount: int}>
     */
    public function eventDeltas(array $event): array
    {
        if (! ($event['active'] ?? false)) {
            return [];
        }
        if ($event['kind'] === 'TRANSFER') {
            return [
                ['account_id' => $event['account_id'], 'amount' => -(int) $event['amount']],
                ['account_id' => $event['target_account_id'], 'amount' => (int) $event['amount']],
            ];
        }
        if ($event['kind'] === 'ADJUST') {
            return [['account_id' => $event['account_id'], 'amount' => (int) ($event['delta'] ?? 0)]];
        }

        return [[
            'account_id' => $event['account_id'],
            'amount' => $this->isIncoming($event['kind']) ? (int) $event['amount'] : -(int) $event['amount'],
        ]];
    }

    /**
     * Unified active & inactive ledger events since Finance_Start_Date.
     *
     * @return array<int, array<string, mixed>>
     */
    public function allEvents(): array
    {
        $start = $this->startDate();
        $accounts = FinanceAccount::query()->pluck('name', 'id')->all();

        $entries = FinanceEntry::query()
            ->with(['order:id,job_no', 'employee:id,name', 'loan:id,name'])
            ->whereDate('entry_date', '>=', $start)
            ->get()
            ->map(function (FinanceEntry $e) use ($accounts) {
                return [
                    'source' => 'entry',
                    'id' => $e->id,
                    'uuid' => $e->entry_uuid,
                    'rev' => (int) $e->revision,
                    'kind' => $e->kind,
                    'date' => $e->entry_date->toDateString(),
                    'time' => $e->created_at?->toIso8601String() ?? $e->entry_date->toDateString().'T00:00:00',
                    'amount' => (int) $e->amount,
                    'account_id' => $e->account_id,
                    'account_name' => $accounts[$e->account_id] ?? '-',
                    'target_account_id' => $e->target_account_id,
                    'target_account_name' => $e->target_account_id ? ($accounts[$e->target_account_id] ?? '-') : null,
                    'description' => $e->description,
                    'category' => $e->category ?? '',
                    'supplier' => $e->supplier ?? '',
                    'order_id' => $e->order_id,
                    'job_no' => $e->order?->job_no ?? '',
                    'employee_id' => $e->employee_id,
                    'employee_name' => $e->employee?->name ?? '',
                    'loan_id' => $e->loan_id,
                    'loan_name' => $e->loan?->name ?? '',
                    'principal' => (int) $e->principal,
                    'interest' => (int) $e->interest,
                    'fee' => (int) $e->fee,
                    'delta' => $e->adjust_delta !== null ? (int) $e->adjust_delta : null,
                    'evidence_url' => $e->evidence_path ? route('finance.entries.evidence', $e->id, false) : null,
                    'notes' => $e->notes ?? '',
                    'active' => (bool) $e->is_active,
                    'reason' => $e->last_reason ?? '',
                ];
            })
            ->all();

        $payments = Payment::query()
            ->with(['order:id,job_no,customer_name'])
            ->whereDate('payment_date', '>=', $start)
            ->get()
            ->map(function (Payment $p) use ($accounts) {
                return [
                    'source' => 'payment',
                    'id' => $p->id,
                    'uuid' => $p->payment_uuid,
                    'rev' => (int) $p->revision,
                    'kind' => 'CUSTOMER',
                    'date' => $p->payment_date->toDateString(),
                    'time' => $p->created_at?->toIso8601String() ?? $p->payment_date->toDateString().'T00:00:00',
                    'amount' => (int) $p->amount,
                    'account_id' => $p->account_id,
                    'account_name' => $p->account_id ? ($accounts[$p->account_id] ?? '-') : 'Belum dipilih',
                    'target_account_id' => null,
                    'target_account_name' => null,
                    'description' => 'Pembayaran '.($p->order?->job_no ?? '#'.$p->order_id).($p->order?->customer_name ? ' · '.$p->order->customer_name : ''),
                    'category' => 'Pembayaran customer',
                    'supplier' => '',
                    'order_id' => $p->order_id,
                    'job_no' => $p->order?->job_no ?? '',
                    'employee_id' => null,
                    'employee_name' => '',
                    'loan_id' => null,
                    'loan_name' => '',
                    'principal' => 0,
                    'interest' => 0,
                    'fee' => 0,
                    'delta' => null,
                    'evidence_url' => null,
                    'notes' => $p->notes ?? '',
                    'active' => (bool) $p->is_active,
                    'reason' => $p->last_reason ?? 'Pencatatan awal',
                ];
            })
            ->all();

        return array_merge($entries, $payments);
    }

    public function accountNetUpTo(array $events, int $accountId, string $upToDate): int
    {
        $net = 0;
        foreach ($events as $e) {
            if ($e['date'] > $upToDate) {
                continue;
            }
            foreach ($this->eventDeltas($e) as $d) {
                if ($d['account_id'] === $accountId) {
                    $net += $d['amount'];
                }
            }
        }

        return $net;
    }

    /**
     * Call within the ledger write transaction so these locks remain held until commit.
     *
     * @return array{balance: int, min: int}
     */
    public function loanProjection(int $loanId, ?array $candidate = null, ?int $openingOverride = null): array
    {
        $loan = Loan::query()->lockForUpdate()->findOrFail($loanId);
        $balance = $openingOverride ?? (int) $loan->opening_balance;
        $min = $balance;

        $entries = FinanceEntry::query()
            ->where('loan_id', $loanId)
            ->where('is_active', true)
            ->when($candidate && isset($candidate['id']), fn ($q) => $q->where('id', '!=', $candidate['id']))
            ->orderBy('entry_date')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->map(fn (FinanceEntry $e) => [
                'date' => $e->entry_date->toDateString(),
                'kind' => $e->kind,
                'amount' => (int) $e->amount,
                'principal' => (int) $e->principal,
            ])
            ->all();

        if ($candidate && ($candidate['active'] ?? true)) {
            $entries[] = $candidate;
            usort($entries, fn ($a, $b) => strcmp($a['date'], $b['date']));
        }

        foreach ($entries as $e) {
            if ($e['kind'] === 'LOAN_DRAW') {
                $balance += (int) $e['amount'];
            } elseif ($e['kind'] === 'LOAN_PAY') {
                $balance -= (int) $e['principal'];
            }
            $min = min($min, $balance);
        }

        return ['balance' => $balance, 'min' => $min];
    }

    /**
     * @return array<string, int>
     */
    public function summarize(array $events, string $from, string $to): array
    {
        $s = [
            'incoming' => 0, 'customer' => 0, 'loanDraw' => 0, 'otherIn' => 0,
            'outgoing' => 0, 'operational' => 0, 'debt' => 0, 'principal' => 0,
            'interest' => 0, 'fee' => 0, 'transfer' => 0, 'adjustment' => 0, 'net' => 0,
        ];

        foreach ($events as $e) {
            if (! $e['active'] || $e['date'] < $from || $e['date'] > $to) {
                continue;
            }
            if ($e['kind'] === 'TRANSFER') {
                $s['transfer'] += $e['amount'];
            } elseif ($e['kind'] === 'ADJUST') {
                $s['adjustment'] += (int) ($e['delta'] ?? 0);
            } elseif ($this->isIncoming($e['kind'])) {
                $s['incoming'] += $e['amount'];
                if ($e['kind'] === 'CUSTOMER') {
                    $s['customer'] += $e['amount'];
                } elseif ($e['kind'] === 'LOAN_DRAW') {
                    $s['loanDraw'] += $e['amount'];
                } else {
                    $s['otherIn'] += $e['amount'];
                }
            } else {
                $s['outgoing'] += $e['amount'];
                if ($e['kind'] === 'LOAN_PAY') {
                    $s['debt'] += $e['amount'];
                    $s['principal'] += $e['principal'];
                    $s['interest'] += $e['interest'];
                    $s['fee'] += $e['fee'];
                } else {
                    $s['operational'] += $e['amount'];
                }
            }
        }
        $s['net'] = $s['incoming'] - $s['outgoing'] + $s['adjustment'];

        return $s;
    }

    public function buildReport(string $from, string $to): array
    {
        $start = $this->startDate();
        $today = Carbon::now('Asia/Jakarta')->toDateString();
        $from = max($from, $start);
        $to = max($to, $from);
        $effective = min($to, $today);

        $events = $this->allEvents();
        $accounts = FinanceAccount::query()->orderBy('id')->get();
        $employees = Employee::query()->orderBy('name')->get();
        $loans = Loan::query()->orderBy('id')->get();

        $summary = $this->summarize($events, $from, $to);
        $unassigned = count(array_filter($events, fn ($e) => $e['active'] && $e['kind'] !== 'TRANSFER' && ! $e['account_id'] && $e['date'] <= $effective));
        $incomplete = $accounts->filter(fn ($a) => $a->opening_balance === null)->count();

        $beforeDay = Carbon::parse($from)->subDay()->toDateString();
        $accountBalances = $accounts->map(function (FinanceAccount $a) use ($events, $start, $from, $to, $effective, $beforeDay) {
            $opening = $a->opening_balance;
            $before = $opening === null ? null : ($from === $start ? (int) $opening : (int) $opening + $this->accountNetUpTo($events, $a->id, $beforeDay));
            $balance = $opening === null ? null : ($effective < $start ? (int) $opening : (int) $opening + $this->accountNetUpTo($events, $a->id, $effective));
            $change = 0;
            foreach ($events as $e) {
                if ($e['date'] < $from || $e['date'] > $to) {
                    continue;
                }
                foreach ($this->eventDeltas($e) as $d) {
                    if ($d['account_id'] === $a->id) {
                        $change += $d['amount'];
                    }
                }
            }

            return [
                'id' => $a->id,
                'code' => $a->code,
                'name' => $a->name,
                'opening_balance' => $opening !== null ? (int) $opening : null,
                'before' => $before,
                'balance' => $balance,
                'change' => $change,
                'is_active' => (bool) $a->is_active,
                'revision' => (int) $a->revision,
            ];
        })->values()->all();

        $summary['opening'] = ($unassigned || $incomplete) ? null : array_sum(array_column($accountBalances, 'before'));
        $summary['balance'] = ($unassigned || $incomplete) ? null : array_sum(array_column($accountBalances, 'balance'));

        $selected = array_values(array_filter($events, fn ($e) => $e['date'] >= $from && $e['date'] <= $to));
        usort($selected, fn ($a, $b) => strcmp($b['date'], $a['date']) ?: strcmp($b['time'], $a['time']));

        $catTotals = [];
        foreach ($selected as $e) {
            if ($e['active'] && ! $this->isIncoming($e['kind']) && ! in_array($e['kind'], ['TRANSFER', 'ADJUST'], true)) {
                $cat = $e['category'] ?: 'Lainnya';
                $catTotals[$cat] = ($catTotals[$cat] ?? 0) + $e['amount'];
            }
        }
        arsort($catTotals);
        $categories = [];
        foreach ($catTotals as $name => $amount) {
            $categories[] = ['name' => $name, 'amount' => $amount];
        }

        // Weekly breakdown (Mon-Sun)
        $weekly = [];
        $cursor = Carbon::parse($from)->startOfWeek(Carbon::MONDAY);
        $guard = 0;
        while ($cursor->toDateString() <= $to && $guard++ < 60) {
            $wFrom = $cursor->toDateString();
            $wTo = $cursor->copy()->addDays(6)->toDateString();
            $a = max($wFrom, $from);
            $b = min($wTo, $to);
            $weekly[] = array_merge(
                ['from' => $wFrom, 'to' => $wTo, 'partial' => $a !== $wFrom || $b !== $wTo],
                $this->summarize($events, $a, $b),
            );
            $cursor->addWeek();
        }

        $loanBalances = $loans->map(function (Loan $l) use ($events, $effective) {
            $outstanding = (int) $l->opening_balance;
            $due = $l->next_due_date?->toDateString() ?? '';
            $rel = array_values(array_filter($events, fn ($e) => $e['active'] && $e['loan_id'] === $l->id && $e['date'] <= $effective));
            usort($rel, fn ($a, $b) => strcmp($a['date'], $b['date']));
            foreach ($rel as $e) {
                if ($e['kind'] === 'LOAN_DRAW') {
                    $outstanding += $e['amount'];
                } elseif ($e['kind'] === 'LOAN_PAY') {
                    $outstanding -= $e['principal'];
                }
            }

            return [
                'id' => $l->id,
                'name' => $l->name,
                'lender' => $l->lender,
                'opening_balance' => (int) $l->opening_balance,
                'outstanding' => $outstanding,
                'installment' => (int) $l->installment,
                'next_due' => $due,
                'overdue' => $outstanding > 0 && $due !== '' && $due < $effective,
                'is_active' => (bool) $l->is_active,
            ];
        })->values()->all();

        $receivables = (int) Order::query()
            ->where('production_status', '!=', 'Batal')
            ->where('remaining', '>', 0)
            ->sum('remaining');

        return [
            'start' => $start,
            'today' => $today,
            'from' => $from,
            'to' => $to,
            'summary' => $summary,
            'accounts' => $accountBalances,
            'employees' => $employees->map(fn (Employee $e) => [
                'id' => $e->id,
                'name' => $e->name,
                'position' => $e->position ?? '',
                'base_salary' => (int) $e->base_salary,
                'is_active' => (bool) $e->is_active,
            ])->values()->all(),
            'loans' => $loanBalances,
            'transactions' => $selected,
            'weekly' => $weekly,
            'categories' => $categories,
            'unassigned' => $unassigned,
            'incomplete' => $incomplete,
            'receivables' => $receivables,
            'categoryOptions' => OptionList::query()
                ->where('category', 'Kategori_Keuangan')
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->pluck('label')
                ->values()
                ->all(),
            'jobs' => Order::query()
                ->where('production_status', '!=', 'Batal')
                ->orderByDesc('id')
                ->limit(100)
                ->get(['id', 'job_no', 'customer_name', 'title', 'remaining'])
                ->map(fn (Order $o) => [
                    'id' => $o->id,
                    'label' => "{$o->job_no} | {$o->customer_name} | {$o->title}",
                    'remaining' => max(0, (int) $o->remaining),
                ])->values()->all(),
        ];
    }
}
