<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\FinanceAccount;
use App\Models\FinanceEntry;
use App\Models\Loan;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\FinanceService;
use Carbon\Carbon;
use Database\Seeders\RedaPrintingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery\MockInterface;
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

    public function test_balance_adjustment_reads_the_ledger_inside_the_write_transaction(): void
    {
        $account = FinanceAccount::query()->where('code', 'KAS-TUNAI')->firstOrFail();
        $account->update(['opening_balance' => 100000]);
        $outerLevel = DB::transactionLevel();
        $this->partialMock(FinanceService::class, function (MockInterface $mock) use ($outerLevel) {
            $mock->shouldReceive('allEvents')->twice()->withArgs(function () use ($outerLevel) {
                $this->assertGreaterThan($outerLevel, DB::transactionLevel());

                return true;
            })->passthru();
        });

        $payload = ['mode' => 'current', 'amount' => 120000];
        $this->post(route('finance.accounts.balance', $account), $payload)->assertSessionHasNoErrors();
        $this->post(route('finance.accounts.balance', $account), $payload)->assertSessionHasNoErrors();

        $adjustments = FinanceEntry::query()->where('kind', 'ADJUST')->where('account_id', $account->id);
        $this->assertSame(1, $adjustments->count());
        $this->assertSame(20000, (int) $adjustments->sum('adjust_delta'));
    }

    public function test_csv_export_neutralizes_formulas_without_changing_numbers_or_stored_text(): void
    {
        $today = now('Asia/Jakarta')->toDateString();
        $account = FinanceAccount::firstOrFail();
        $account->update(['name' => '@SUM(1,2)']);
        $order = Order::create([
            'job_no' => '=1+1', 'customer_name' => 'CSV', 'segment' => 'broker',
            'title' => 'Ekspor', 'entry_date' => $today,
        ]);
        $cases = [
            ['=1+1', true],
            ['+SUM(1,2)', true],
            ['-1+2', true],
            ['@SUM(1,2)', true],
            [" \t=1+1", true],
            ["\r\n=1+1", true],
            ["\u{FEFF}=1+1", true],
            ["\u{00A0}=1+1", true],
            ["\u{200B}=1+1", true],
            ['＝1+1', true],
            ['＋1+1', true],
            ['－1+1', true],
            ['＠SUM(1,2)', true],
            ["\tCatatan", true],
            ["\rCatatan", true],
            ["\nCatatan", true],
            ['teks\\",=1+1', false],
            ['Tinta "CMYK", isi; lainnya', false],
            ["Baris 1\nBaris 2", false],
            ['Cetak buku', false],
            ['', false],
        ];
        $expectedRows = [];
        foreach ($cases as $i => [$text, $protect]) {
            $amount = $i === 0 ? -12345 : 10000 + $i;
            $entry = FinanceEntry::create([
                'entry_uuid' => (string) Str::uuid(), 'kind' => 'EXPENSE', 'entry_date' => $today,
                'account_id' => $account->id, 'order_id' => $order->id, 'category' => '+1+1',
                'description' => $text, 'notes' => $text, 'amount' => $amount, 'is_active' => true,
            ]);
            $expectedRows[$amount] = [$protect ? "\t".$text : $text, $entry->id, $text];
        }

        $csv = $this->get('/finance/export?from='.$today.'&to='.$today)->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("\"\t=1+1\"", $csv);
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, $csv);
        fseek($stream, 3);
        try {
            $this->assertSame(['Tanggal', 'Jenis', 'Kategori', 'Keterangan', 'Rekening', 'Job', 'Nominal', 'Status', 'Catatan'], fgetcsv($stream, escape: ''));
            $count = 0;
            while (($row = fgetcsv($stream, escape: '')) !== false) {
                $this->assertCount(9, $row);
                $amount = (int) $row[6];
                $this->assertArrayHasKey($amount, $expectedRows);
                [$expectedText, $entryId, $storedText] = $expectedRows[$amount];
                $this->assertSame([
                    $today, 'EXPENSE', "\t+1+1", $expectedText, "\t@SUM(1,2)", "\t=1+1",
                    (string) $amount, 'Aktif', $expectedText,
                ], $row);
                $this->assertSame($storedText, FinanceEntry::findOrFail($entryId)->description);
                unset($expectedRows[$amount]);
                $count++;
            }
            $this->assertSame(count($cases), $count);
            $this->assertSame([], $expectedRows);
        } finally {
            fclose($stream);
        }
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

    public function test_loan_payments_check_the_latest_balance_inside_the_write_transaction(): void
    {
        $outerLevel = DB::transactionLevel();
        $this->partialMock(FinanceService::class, function (MockInterface $mock) use ($outerLevel) {
            $mock->shouldReceive('loanProjection')->twice()->withArgs(function () use ($outerLevel) {
                $this->assertGreaterThan($outerLevel, DB::transactionLevel());

                return true;
            })->passthru();
        });
        $loan = Loan::create(['name' => 'Pinjaman', 'lender' => 'Bank', 'opening_balance' => 100000]);
        $payload = [
            'kind' => 'LOAN_PAY', 'entry_date' => now('Asia/Jakarta')->toDateString(),
            'account_id' => FinanceAccount::firstOrFail()->id, 'loan_id' => $loan->id,
            'description' => 'Cicilan', 'principal' => 80000, 'request_id' => 'loan-payment-first',
        ];
        $this->post('/finance/entries', $payload)->assertSessionHasNoErrors();
        $payload['request_id'] = 'loan-payment-second';
        $this->postJson('/finance/entries', $payload)->assertUnprocessable()->assertJsonValidationErrors('principal');

        $this->assertSame(1, FinanceEntry::where('loan_id', $loan->id)->count());
        $this->assertSame(20000, 100000 - (int) FinanceEntry::where('loan_id', $loan->id)->sum('principal'));
        $this->assertDatabaseCount('finance_entry_revisions', 1);
    }

    public function test_loan_draw_cannot_be_canceled_until_dependent_repayment_is_canceled(): void
    {
        $loan = Loan::create(['name' => 'Pinjaman', 'lender' => 'Bank', 'opening_balance' => 0]);
        $payload = [
            'kind' => 'LOAN_DRAW', 'entry_date' => now('Asia/Jakarta')->toDateString(),
            'account_id' => FinanceAccount::firstOrFail()->id, 'loan_id' => $loan->id,
            'description' => 'Pencairan', 'amount' => 100000,
        ];
        $this->post('/finance/entries', $payload)->assertSessionHasNoErrors();
        $draw = FinanceEntry::where('kind', 'LOAN_DRAW')->firstOrFail();
        $payload = array_replace($payload, ['kind' => 'LOAN_PAY', 'description' => 'Cicilan', 'principal' => 80000]);
        $this->post('/finance/entries', $payload)->assertSessionHasNoErrors();
        $repayment = FinanceEntry::where('kind', 'LOAN_PAY')->firstOrFail();

        $outerLevel = DB::transactionLevel();
        $this->partialMock(FinanceService::class, function (MockInterface $mock) use ($outerLevel) {
            $mock->shouldReceive('loanProjection')->times(3)->withArgs(function () use ($outerLevel) {
                $this->assertGreaterThan($outerLevel, DB::transactionLevel());

                return true;
            })->passthru();
        });
        $this->post('/finance/entries/'.$draw->id.'/cancel', ['reason' => 'Koreksi'])->assertSessionHasErrors('reason');
        $this->assertTrue($draw->fresh()->is_active);
        $this->assertSame(1, (int) $draw->fresh()->revision);

        $this->post('/finance/entries/'.$repayment->id.'/cancel', ['reason' => 'Koreksi'])->assertSessionHasNoErrors();
        $this->post('/finance/entries/'.$draw->id.'/cancel', ['reason' => 'Koreksi'])->assertSessionHasNoErrors();
        $this->assertFalse($draw->fresh()->is_active);
        $this->assertFalse($repayment->fresh()->is_active);
        $this->post('/finance/entries/'.$draw->id.'/cancel', ['reason' => 'Ulang'])->assertSessionHasErrors('reason');
        $this->assertSame(2, (int) $draw->fresh()->revision);
        $this->assertDatabaseCount('finance_entry_revisions', 4);
    }
}
