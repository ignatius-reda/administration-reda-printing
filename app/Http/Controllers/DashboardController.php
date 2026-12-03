<?php

namespace App\Http\Controllers;

use App\Models\BusinessSetting;
use App\Models\FinanceEntry;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $segment = in_array($request->query('segment'), ['broker', 'real'], true)
            ? $request->query('segment')
            : 'broker';

        $period = in_array($request->query('period'), ['day', 'week', 'month'], true)
            ? $request->query('period')
            : 'week';

        $today = Carbon::now('Asia/Jakarta')->startOfDay();
        $todayIso = $today->toDateString();
        $finStart = BusinessSetting::getValue('Finance_Start_Date', '2026-10-19') ?: '2026-10-19';

        $segmentOrders = Order::query()
            ->where('segment', $segment)
            ->orderByDesc('id')
            ->get();

        $activeCount = 0;
        $lateCount = 0;
        $unpaidTotal = 0;
        $unpaidCount = 0;
        $attentionQueue = [];

        foreach ($segmentOrders as $order) {
            if ($order->production_status === 'Batal') {
                continue;
            }

            $isFinishedAndPaid = $order->production_status === 'Selesai' && $order->remaining <= 0;
            if (! $isFinishedAndPaid) {
                $activeCount++;
            }

            $deadlineIso = $order->deadline?->toDateString() ?? '';
            $dueIso = $order->due_date?->toDateString() ?? '';

            $isProductionOpen = ! in_array($order->production_status, ['Siap Diambil', 'Selesai'], true);
            if ($deadlineIso !== '' && $deadlineIso < $todayIso && $isProductionOpen) {
                $lateCount++;
            }

            if ($order->remaining > 0) {
                $unpaidTotal += (int) $order->remaining;
                $unpaidCount++;
            }

            $actions = [];
            if ($isProductionOpen) {
                $actions[] = ['type' => 'production', 'date' => $deadlineIso];
            }
            if ($order->total > 0 && $order->remaining > 0) {
                $actions[] = ['type' => 'payment', 'date' => $dueIso];
            }

            if ($actions === []) {
                continue;
            }

            $dated = array_values(array_filter(array_column($actions, 'date')));
            sort($dated);
            $overdue = array_values(array_filter($dated, fn (string $d) => $d < $todayIso));

            usort($actions, function (array $a, array $b) {
                $ad = $a['date'] ?: '9999-12-31';
                $bd = $b['date'] ?: '9999-12-31';

                return strcmp($ad, $bd) ?: ($a['type'] === 'production' ? -1 : 1);
            });

            $attentionQueue[] = [
                'id' => $order->id,
                'job_no' => $order->job_no,
                'customer_name' => $order->customer_name,
                'title' => $order->title,
                'production_status' => $order->production_status,
                'remaining' => (int) $order->remaining,
                'rank' => count($overdue) > 0 ? 0 : (count($dated) > 0 ? 1 : 2),
                'priority_date' => $overdue[0] ?? $dated[0] ?? '',
                'actions' => $actions,
            ];
        }

        usort($attentionQueue, function (array $a, array $b) {
            return ($a['rank'] <=> $b['rank'])
                ?: strcmp($a['priority_date'], $b['priority_date'])
                ?: strcmp($a['job_no'], $b['job_no']);
        });

        $trend = $this->buildTrend($period, $today, $finStart);

        return Inertia::render('dashboard', [
            'segment' => $segment,
            'period' => $period,
            'todayIso' => $todayIso,
            'kpis' => [
                'activeCount' => $activeCount,
                'lateCount' => $lateCount,
                'unpaidTotal' => $unpaidTotal,
                'unpaidCount' => $unpaidCount,
            ],
            'trend' => $trend,
            'attentionQueue' => array_slice($attentionQueue, 0, 20),
        ]);
    }

    /**
     * @return array<int, array{from: string, to: string, label: string, invoice: int, expense: int}>
     */
    private function buildTrend(string $period, Carbon $today, string $finStart): array
    {
        $todayIso = $today->toDateString();
        $count = $period === 'day' ? 14 : ($period === 'week' ? 8 : 6);
        $monday = $today->copy()->startOfWeek(Carbon::MONDAY);
        $bins = [];

        for ($i = $count - 1; $i >= 0; $i--) {
            if ($period === 'day') {
                $from = $today->copy()->subDays($i)->toDateString();
                $to = $from;
                $label = Carbon::parse($from)->format('d/m');
            } elseif ($period === 'week') {
                $start = $monday->copy()->subWeeks($i);
                $from = $start->toDateString();
                $to = $start->copy()->addDays(6)->toDateString();
                $label = $start->format('d/m');
            } else {
                $start = $today->copy()->startOfMonth()->subMonths($i);
                $from = $start->toDateString();
                $to = $start->copy()->endOfMonth()->toDateString();
                $label = $start->locale('id')->translatedFormat('M Y');
            }

            if ($to < $finStart) {
                continue;
            }

            $bins[] = [
                'from' => max($from, $finStart),
                'to' => min($to, $todayIso),
                'label' => $label,
                'invoice' => 0,
                'expense' => 0,
            ];
        }

        if ($bins === []) {
            return [];
        }

        $minDate = $bins[0]['from'];
        $maxDate = $bins[count($bins) - 1]['to'];

        $orders = Order::query()
            ->where('production_status', '!=', 'Batal')
            ->whereNotNull('invoice_date')
            ->whereDate('invoice_date', '>=', $minDate)
            ->whereDate('invoice_date', '<=', $maxDate)
            ->get(['invoice_date', 'total']);

        $expenses = FinanceEntry::query()
            ->where('is_active', true)
            ->whereNotIn('kind', ['LOAN_DRAW', 'OTHER_IN', 'TRANSFER', 'ADJUST'])
            ->whereDate('entry_date', '>=', $minDate)
            ->whereDate('entry_date', '<=', $maxDate)
            ->get(['entry_date', 'amount']);

        foreach ($bins as &$bin) {
            foreach ($orders as $order) {
                $d = $order->invoice_date->toDateString();
                if ($d >= $bin['from'] && $d <= $bin['to']) {
                    $bin['invoice'] += (int) $order->total;
                }
            }
            foreach ($expenses as $entry) {
                $d = $entry->entry_date->toDateString();
                if ($d >= $bin['from'] && $d <= $bin['to']) {
                    $bin['expense'] += (int) $entry->amount;
                }
            }
        }
        unset($bin);

        return $bins;
    }
}
