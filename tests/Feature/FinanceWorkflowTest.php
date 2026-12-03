<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\FinanceAccount;
use App\Models\FinanceEntry;
use App\Models\Loan;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RedaPrintingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RedaPrintingSeeder::class);
        $this->actingAs(User::factory()->create());
    }

    public function test_finance_page_loads_and_balance_adjust_and_expense_work(): void
    {
        $kas = FinanceAccount::query()->where('code', 'KAS-TUNAI')->firstOrFail();
        $bank = FinanceAccount::query()->where('code', 'BANK-OPERASIONAL')->firstOrFail();
        $today = Carbon::now('Asia/Jakarta')->toDateString();

        // Set opening balances
        $this->post("/finance/accounts/{$kas->id}/balance", [
            'mode' => 'opening',
            'amount' => 5000000,
        ])->assertRedirect();

        $this->post("/finance/accounts/{$bank->id}/balance", [
            'mode' => 'opening',
            'amount' => 10000000,
        ])->assertRedirect();

        // Record expense & internal transfer
        $this->post('/finance/entries', [
            'kind' => 'EXPENSE',
            'entry_date' => $today,
            'account_id' => $kas->id,
            'description' => 'Beli tinta CMYK',
            'category' => 'Tinta',
            'amount' => 1000000,
        ])->assertRedirect();

        $this->post('/finance/entries', [
            'kind' => 'TRANSFER',
            'entry_date' => $today,
            'account_id' => $bank->id,
            'target_account_id' => $kas->id,
            'description' => 'Tarik tunai kas',
            'amount' => 2000000,
        ])->assertRedirect();

        // Reconcile actual balance on Kas (expected: 5jt - 1jt + 2jt = 6jt; actual: 6.2jt => +200k ADJUST)
        $this->post("/finance/accounts/{$kas->id}/balance", [
            'mode' => 'current',
            'date' => $today,
            'amount' => 6200000,
            'reason' => 'Selisih kas fisik',
        ])->assertRedirect();

        $this->assertDatabaseHas('finance_entries', [
            'kind' => 'ADJUST',
            'account_id' => $kas->id,
            'adjust_delta' => 200000,
        ]);

        // CSV Export
        $this->get("/finance/export?from={$today}&to={$today}")
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_loan_overpay_is_rejected_and_salary_duplicate_guarded(): void
    {
        $bank = FinanceAccount::query()->where('code', 'BANK-OPERASIONAL')->firstOrFail();
        $today = Carbon::now('Asia/Jakarta')->toDateString();

        $emp = Employee::create(['name' => 'Budi', 'position' => 'Operator', 'base_salary' => 3000000]);
        $loan = Loan::create(['name' => 'KUR', 'lender' => 'BCA', 'opening_balance' => 1000000, 'installment' => 500000]);

        // Overpaying loan principal (> 1.000.000) must fail
        $this->post('/finance/entries', [
            'kind' => 'LOAN_PAY',
            'entry_date' => $today,
            'account_id' => $bank->id,
            'loan_id' => $loan->id,
            'description' => 'Cicilan kelebihan',
            'principal' => 1500000,
            'interest' => 50000,
            'fee' => 0,
        ])->assertSessionHasErrors('principal');

        // Salary recorded once succeeds; duplicate same period fails
        $payload = [
            'kind' => 'SALARY',
            'entry_date' => $today,
            'account_id' => $bank->id,
            'employee_id' => $emp->id,
            'period_from' => '2026-11-01',
            'period_to' => '2026-11-30',
            'salary_base' => 3000000,
            'salary_extra' => 200000,
            'salary_deduction' => 0,
            'description' => 'Gaji November',
        ];
        $this->post('/finance/entries', $payload)->assertRedirect();
        $this->post('/finance/entries', $payload)->assertSessionHasErrors('employee_id');
    }

    public function test_canceling_customer_payment_recalculates_order_and_creates_revision(): void
    {
        $bank = FinanceAccount::query()->where('code', 'BANK-OPERASIONAL')->firstOrFail();
        $today = Carbon::now('Asia/Jakarta')->toDateString();

        $order = Order::create([
            'job_no' => 'INV-RPE/501',
            'customer_name' => 'PT Maju',
            'segment' => 'broker',
            'title' => 'Cetak Brosur',
            'entry_date' => $today,
            'total' => 2000000,
            'paid' => 0,
            'remaining' => 2000000,
        ]);

        $this->post('/finance/entries', [
            'kind' => 'CUSTOMER',
            'entry_date' => $today,
            'account_id' => $bank->id,
            'order_id' => $order->id,
            'description' => 'DP Brosur',
            'amount' => 1000000,
        ])->assertRedirect();

        $order->refresh();
        $this->assertSame(1000000, (int) $order->paid);
        $this->assertSame(1000000, (int) $order->remaining);

        $payment = Payment::query()->firstOrFail();
        $this->post("/finance/payments/{$payment->id}/cancel", [
            'reason' => 'Salah nominal',
        ])->assertRedirect();

        $order->refresh();
        $this->assertSame(0, (int) $order->paid);
        $this->assertSame(2000000, (int) $order->remaining);
        $this->assertDatabaseHas('payment_revisions', ['payment_id' => $payment->id, 'revision' => 2]);
        $this->assertFalse((bool) $payment->fresh()->is_active);
    }
}
