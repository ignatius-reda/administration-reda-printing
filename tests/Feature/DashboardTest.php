<?php

namespace Tests\Feature;

use App\Models\FinanceAccount;
use App\Models\FinanceEntry;
use App\Models\Order;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_authenticated_users_can_visit_the_dashboard(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('segment', 'broker')
                ->where('period', 'week')
                ->has('kpis')
                ->has('trend')
                ->has('attentionQueue')
            );
    }

    public function test_dashboard_computes_segment_kpis_and_priority_queue_order(): void
    {
        $this->actingAs(User::factory()->create());
        $today = Carbon::now('Asia/Jakarta')->startOfDay();

        // Broker: overdue production + unpaid
        Order::create([
            'job_no' => 'INV-RPE/201',
            'customer_name' => 'Pak Rahman',
            'segment' => 'broker',
            'title' => 'Buku Tahunan',
            'entry_date' => $today->copy()->subDays(5),
            'deadline' => $today->copy()->subDays(2),
            'production_status' => 'Cetak',
            'total' => 10000000,
            'paid' => 4000000,
            'remaining' => 6000000,
            'due_date' => $today->copy()->addDays(4),
        ]);

        // Broker: upcoming production
        Order::create([
            'job_no' => 'INV-RPE/202',
            'customer_name' => 'CV Sinar',
            'segment' => 'broker',
            'title' => 'Brosur Promo',
            'entry_date' => $today->copy()->subDays(1),
            'deadline' => $today->copy()->addDays(3),
            'production_status' => 'Plat',
            'total' => 2000000,
            'paid' => 0,
            'remaining' => 2000000,
            'due_date' => $today->copy()->addDays(7),
        ]);

        // Broker: canceled (must be ignored in KPIs & queue)
        Order::create([
            'job_no' => 'INV-RPE/203',
            'customer_name' => 'Batal Client',
            'segment' => 'broker',
            'title' => 'Order Batal',
            'entry_date' => $today,
            'deadline' => $today->copy()->subDays(1),
            'production_status' => 'Batal',
            'total' => 5000000,
            'paid' => 0,
            'remaining' => 5000000,
        ]);

        // Real segment (must not leak into broker KPIs)
        Order::create([
            'job_no' => 'INV-RPE/204',
            'customer_name' => 'Kafe Senja',
            'segment' => 'real',
            'title' => 'Menu Laminasi',
            'entry_date' => $today,
            'deadline' => $today->copy()->addDays(2),
            'production_status' => 'Cetak',
            'total' => 1500000,
            'paid' => 500000,
            'remaining' => 1000000,
        ]);

        $this->get('/dashboard?segment=broker')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('segment', 'broker')
                ->where('kpis.activeCount', 2)
                ->where('kpis.lateCount', 1)
                ->where('kpis.unpaidTotal', 8000000)
                ->where('kpis.unpaidCount', 2)
                ->has('attentionQueue', 2)
                ->where('attentionQueue.0.job_no', 'INV-RPE/201')
                ->where('attentionQueue.0.rank', 0)
                ->where('attentionQueue.1.job_no', 'INV-RPE/202')
                ->where('attentionQueue.1.rank', 1)
            );

        $this->get('/dashboard?segment=real')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('segment', 'real')
                ->where('kpis.activeCount', 1)
                ->where('kpis.lateCount', 0)
                ->where('kpis.unpaidTotal', 1000000)
                ->has('attentionQueue', 1)
                ->where('attentionQueue.0.job_no', 'INV-RPE/204')
            );
    }

    public function test_dashboard_trend_aggregates_invoices_and_outgoing_expenses(): void
    {
        $this->actingAs(User::factory()->create());
        $today = Carbon::now('Asia/Jakarta')->startOfDay();

        $account = FinanceAccount::create([
            'code' => 'KAS-TUNAI',
            'name' => 'Kas tunai',
            'opening_balance' => 1000000,
            'is_active' => true,
        ]);

        Order::create([
            'job_no' => 'INV-RPE/301',
            'customer_name' => 'Client A',
            'segment' => 'broker',
            'title' => 'Cetak Buku',
            'entry_date' => $today,
            'invoice_date' => $today,
            'production_status' => 'Selesai',
            'total' => 7500000,
            'paid' => 7500000,
            'remaining' => 0,
        ]);

        // Outgoing operational expense (counted)
        FinanceEntry::create([
            'entry_uuid' => (string) Str::uuid(),
            'kind' => 'EXPENSE',
            'entry_date' => $today,
            'account_id' => $account->id,
            'description' => 'Beli tinta',
            'category' => 'Tinta',
            'amount' => 1250000,
            'is_active' => true,
        ]);

        // Internal transfer (must NOT be counted as expense)
        FinanceEntry::create([
            'entry_uuid' => (string) Str::uuid(),
            'kind' => 'TRANSFER',
            'entry_date' => $today,
            'account_id' => $account->id,
            'description' => 'Transfer internal',
            'category' => 'Transfer internal',
            'amount' => 500000,
            'is_active' => true,
        ]);

        $this->get('/dashboard?period=day')
            ->assertOk()
            ->assertInertia(function (Assert $page) {
                $trend = $page->toArray()['props']['trend'];
                $totalInvoice = array_sum(array_column($trend, 'invoice'));
                $totalExpense = array_sum(array_column($trend, 'expense'));

                $this->assertSame(7500000, $totalInvoice);
                $this->assertSame(1250000, $totalExpense);
            });
    }
}
