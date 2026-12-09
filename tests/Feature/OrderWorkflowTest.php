<?php

namespace Tests\Feature;

use App\Models\FinanceAccount;
use App\Models\Order;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RedaPrintingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RedaPrintingSeeder::class);
        $this->actingAs(User::factory()->create());
    }

    public function test_can_create_spk_with_auto_numbering_and_customer_upsert(): void
    {
        $response = $this->post('/spk', [
            'segment' => 'broker',
            'customer_name' => 'Pak Rahman',
            'customer_phone' => '081234567890',
            'customer_address' => 'Jl. Raya Bogor No. 10',
            'title' => 'Buku Lagu Natal',
            'order_type' => 'Buku',
            'deadline' => Carbon::now('Asia/Jakarta')->addDays(5)->toDateString(),
            'priority' => 'Urgent',
            'received_by' => 'Admin',
            'details' => [
                ['print_type' => 'Buku', 'title' => 'COVER', 'paper_type' => 'AC 230', 'quantity' => 1000],
                ['print_type' => 'Buku', 'title' => 'ISI', 'paper_type' => 'HVS 70 gr', 'quantity' => 5000],
            ],
        ]);

        $order = Order::query()->firstOrFail();
        $response->assertRedirect("/spk/{$order->id}");
        $this->assertSame('INV-RPE/120', $order->job_no);
        $this->assertSame(2, $order->details()->count());
        $this->assertDatabaseHas('customers', ['name' => 'Pak Rahman', 'customer_code' => 'C0001']);
    }

    public function test_broker_invoice_lipat_formula_payment_guard_and_pdfs(): void
    {
        $this->post('/spk', [
            'segment' => 'broker',
            'customer_name' => 'CV Sinar',
            'title' => 'Majalah Bulanan',
            'priority' => 'Biasa',
            'details' => [['print_type' => 'Majalah', 'title' => 'ISI', 'quantity' => 5000]],
        ]);

        $order = Order::query()->firstOrFail();
        $account = FinanceAccount::query()->firstOrFail();
        $today = Carbon::now('Asia/Jakarta')->toDateString();

        // Save invoice: 10 plat x 100.000 = 1.000.000 + Lipat 5000 lembar 2x = 150.000 + (2 * 10 * 2000) = 190.000 => 1.190.000
        $this->put("/invoices/{$order->id}", [
            'due_date' => Carbon::now('Asia/Jakarta')->addDays(14)->toDateString(),
            'extra_cost' => 10000,
            'discount' => 0,
            'ppn_percent' => 0,
            'material_cost' => 400000,
            'other_cost' => 100000,
            'items' => [
                ['item_type' => 'Cetak', 'description' => 'Cetak isi', 'qty' => 10, 'unit_price' => 100000, 'calc_mode' => 'unit'],
                ['item_type' => 'Lipat', 'description' => 'Lipat isi', 'qty' => 5000, 'folds' => 2],
            ],
            'dp_amount' => 500000,
            'payment_account_id' => $account->id,
            'payment_date' => $today,
            'payment_request_id' => 'req-dp-1234567890',
        ])->assertRedirect("/invoices/{$order->id}");

        $order->refresh();
        $this->assertSame(1190000, (int) $order->subtotal);
        $this->assertSame(1200000, (int) $order->total);
        $this->assertSame(500000, (int) $order->paid);
        $this->assertSame(700000, (int) $order->remaining);
        $this->assertSame(700000, (int) $order->margin);

        // Duplicate payment blocked unless confirmed
        $this->post("/jobs/{$order->id}/payments", [
            'amount' => 500000,
            'account_id' => $account->id,
            'payment_date' => $today,
        ])->assertSessionHasErrors('amount');

        // Delete job blocked because payment exists in finance book
        $this->delete("/jobs/{$order->id}")->assertSessionHasErrors('job');
        $this->assertDatabaseHas('orders', ['id' => $order->id]);

        // Both SPK and Invoice PDFs stream cleanly
        $this->get("/jobs/{$order->id}/pdf/spk")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->get("/jobs/{$order->id}/pdf/invoice")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_job_numbers_are_not_reused_after_deleting_legacy_or_new_jobs(): void
    {
        $legacy = Order::create([
            'job_no' => 'INV-RPE/701',
            'customer_name' => 'CV Lama',
            'segment' => 'broker',
            'title' => 'Job lama',
            'entry_date' => '2026-11-01',
        ]);
        $payload = [
            'segment' => 'broker',
            'customer_name' => 'CV Baru',
            'title' => 'Job pengganti',
            'priority' => 'Biasa',
            'details' => [['print_type' => 'Buku']],
        ];

        $this->delete("/jobs/{$legacy->id}")->assertRedirect(route('jobs.index'));
        $this->post('/spk', $payload)->assertSessionHasNoErrors();
        $created = Order::firstOrFail();
        $this->assertSame('INV-RPE/702', $created->job_no);

        $this->delete("/jobs/{$created->id}")->assertRedirect(route('jobs.index'));
        $this->post('/spk', $payload)->assertSessionHasNoErrors();
        $this->assertSame('INV-RPE/703', Order::firstOrFail()->job_no);
    }

    public function test_all_customer_payment_forms_use_the_same_finance_start_date(): void
    {
        $order = Order::create([
            'job_no' => 'INV-RPE/701',
            'customer_name' => 'CV Pelanggan',
            'segment' => 'broker',
            'title' => 'Job pembayaran',
            'entry_date' => '2026-10-19',
            'total' => 10000,
            'remaining' => 10000,
        ]);
        $accountId = FinanceAccount::firstOrFail()->id;
        $invoice = [
            'due_date' => '2026-10-25',
            'items' => [['description' => 'Cetak', 'qty' => 1, 'unit_price' => 10000]],
            'dp_amount' => 2000,
            'payment_account_id' => $accountId,
        ];
        $job = ['amount' => 3000, 'account_id' => $accountId];
        $finance = $job + ['kind' => 'CUSTOMER', 'order_id' => $order->id, 'description' => 'Pembayaran'];

        $this->postJson("/jobs/{$order->id}/payments", $job + ['payment_date' => '2026-10-18'])
            ->assertUnprocessable()->assertJsonValidationErrors('payment_date');
        $this->putJson("/invoices/{$order->id}", $invoice + ['payment_date' => '2026-10-18'])
            ->assertUnprocessable()->assertJsonValidationErrors('payment_date');
        $this->postJson('/finance/entries', $finance + ['entry_date' => '2026-10-18'])
            ->assertUnprocessable()->assertJsonValidationErrors('entry_date');
        $this->assertDatabaseCount('payments', 0);

        $this->put("/invoices/{$order->id}", $invoice + ['payment_date' => '2026-10-19'])->assertSessionHasNoErrors();
        $this->post("/jobs/{$order->id}/payments", $job + ['payment_date' => '2026-10-19'])->assertSessionHasNoErrors();
        $this->post('/finance/entries', array_replace($finance, ['entry_date' => '2026-10-19', 'amount' => 1000]))
            ->assertSessionHasNoErrors();

        $this->assertSame(6000, $order->fresh()->paid);
        $this->assertSame(4000, $order->fresh()->remaining);
        $this->assertDatabaseCount('payments', 3);
    }

    public function test_payment_rechecks_job_status_after_route_binding(): void
    {
        $order = Order::create([
            'job_no' => 'INV-RPE/701',
            'customer_name' => 'CV Pelanggan',
            'segment' => 'broker',
            'title' => 'Job dibatalkan',
            'entry_date' => '2026-10-19',
            'production_status' => 'Baru',
        ]);
        $changed = false;
        Order::retrieved(function (Order $loaded) use ($order, &$changed) {
            if (! $changed && $loaded->id === $order->id) {
                $changed = true;
                Order::whereKey($order->id)->update(['production_status' => 'Batal']);
            }
        });

        $this->postJson("/jobs/{$order->id}/payments", [
            'amount' => 1000,
            'account_id' => FinanceAccount::firstOrFail()->id,
            'payment_date' => '2026-10-19',
        ])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_real_segment_invoice_calculates_production_cost_and_margin(): void
    {
        $this->post('/spk', [
            'segment' => 'real',
            'customer_name' => 'Kafe Senja',
            'title' => 'Menu Laminasi',
            'priority' => 'Biasa',
            'details' => [['print_type' => 'Lainnya', 'title' => 'Menu', 'quantity' => 100]],
        ]);

        $order = Order::query()->firstOrFail();

        $this->put("/invoices/{$order->id}", [
            'quantity_count' => 100,
            'quantity_unit' => 'pcs',
            'due_date' => Carbon::now('Asia/Jakarta')->addDays(7)->toDateString(),
            'calculation' => [
                'rows' => [
                    ['nama' => 'Kertas AC 260', 'satuan' => 'lembar', 'qty' => 100, 'harga' => 5000],
                    ['nama' => 'Laminasi', 'satuan' => 'pcs', 'qty' => 100, 'harga' => 1000],
                ],
                'mode' => 'persen',
                'nilai' => 50,
            ],
        ])->assertRedirect("/invoices/{$order->id}");

        $order->refresh();
        // Biaya = 600.000, profit 50% = 300.000, total = 900.000
        $this->assertSame(900000, (int) $order->total);
        $this->assertSame(600000, (int) $order->material_cost);
        $this->assertSame(300000, (int) $order->margin);
    }

    public function test_invoice_discount_cannot_make_totals_negative_or_write_a_payment(): void
    {
        foreach (['broker', 'real'] as $segment) {
            $order = Order::create([
                'job_no' => 'DISCOUNT-'.$segment,
                'customer_name' => 'Customer',
                'segment' => $segment,
                'title' => 'Buku',
                'entry_date' => now('Asia/Jakarta')->toDateString(),
                'subtotal' => 10000,
                'total' => 10000,
                'remaining' => 10000,
            ]);
            $originalItem = $order->invoiceItems()->create([
                'line_no' => 1, 'item_type' => 'Cetak', 'description' => 'Item tersimpan',
                'qty' => 1, 'unit_price' => 10000, 'subtotal' => 10000,
            ]);
            $before = $order->fresh()->toArray();
            $payload = [
                'due_date' => now('Asia/Jakarta')->addWeek()->toDateString(),
                'extra_cost' => 5000,
                'discount' => 15001,
                'ppn_percent' => 10,
                'items' => [['item_type' => 'Cetak', 'description' => 'Item baru', 'qty' => 1, 'unit_price' => 10000]],
                'quantity_count' => 1,
                'calculation' => ['rows' => [['nama' => 'Bahan', 'qty' => 1, 'harga' => 10000]], 'mode' => 'rupiah', 'nilai' => 0],
                'dp_amount' => 1000,
                'payment_account_id' => FinanceAccount::firstOrFail()->id,
                'payment_date' => now('Asia/Jakarta')->toDateString(),
            ];

            $this->putJson('/invoices/'.$order->id, $payload)->assertUnprocessable()->assertJsonValidationErrors('discount');
            $this->assertSame($before, $order->fresh()->toArray());
            $this->assertDatabaseHas('invoice_items', ['id' => $originalItem->id, 'description' => 'Item tersimpan']);
            $this->assertSame(1, $order->invoiceItems()->count());
            $this->assertDatabaseCount('payments', 0);

            $payload['dp_amount'] = 0;
            $payload['discount'] = 15000;
            $this->put('/invoices/'.$order->id, $payload)->assertSessionHasNoErrors();
            $this->assertSame(0, (int) $order->fresh()->total);

            $payload['discount'] = 12000;
            $this->put('/invoices/'.$order->id, $payload)->assertSessionHasNoErrors();
            $this->assertSame(3300, (int) $order->fresh()->total);
        }
    }
}
