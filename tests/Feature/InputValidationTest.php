<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Database\Seeders\RedaPrintingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InputValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RedaPrintingSeeder::class);
        $this->actingAs(User::factory()->create());
    }

    public function test_malformed_and_excessive_invoice_rows_do_not_change_the_invoice(): void
    {
        $this->post('/spk', ['segment' => 'broker', 'customer_name' => 'Audit', 'title' => 'Buku', 'priority' => 'Biasa', 'details' => [['print_type' => 'Buku']]])->assertSessionHasNoErrors();
        $order = Order::firstOrFail();
        $row = ['item_type' => 'Cetak', 'description' => 'Isi buku', 'qty' => 1, 'unit_price' => 10000];
        $payload = ['due_date' => now()->addWeek()->toDateString(), 'items' => [$row]];
        $this->put('/invoices/'.$order->id, $payload)->assertSessionHasNoErrors();

        $cases = [
            [array_replace($row, ['description' => ['invalid']]), 'items.0.description'],
            [array_replace($row, ['description' => str_repeat('x', 256)]), 'items.0.description'],
            [array_replace($row, ['qty' => '1e100']), 'items.0.qty'],
            [array_replace($row, ['components_json' => [['name' => [], 'value' => 1]]]), 'items.0.components_json.0.name'],
        ];
        foreach ($cases as [$badRow, $field]) {
            $this->putJson('/invoices/'.$order->id, array_replace($payload, ['items' => [$badRow]]))
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->putJson('/invoices/'.$order->id, array_replace($payload, ['items' => array_fill(0, 101, $row)]))
            ->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->assertSame(10000, (int) $order->fresh()->total);
        $this->assertSame(1, $order->invoiceItems()->count());
    }

    public function test_invalid_calculator_structures_are_validation_errors(): void
    {
        $payload = ['mode' => 'ongkos', 'nama' => 'Audit', 'satuan' => 'buku', 'plats' => ['invalid-key' => ['oplah' => 1]], 'extra' => [['nama' => ['invalid'], 'qty' => 1, 'harga' => 10]], 'fields' => ['druk' => ['invalid']]];
        $this->postJson('/calculator/quotes', $payload)->assertUnprocessable()
            ->assertJsonValidationErrors(['plats', 'extra.0.nama', 'fields.druk']);
        $this->assertDatabaseCount('quotes', 0);
    }

    public function test_invoice_form_can_submit_the_unused_calculation_section(): void
    {
        $this->post('/spk', ['segment' => 'broker', 'customer_name' => 'Audit', 'title' => 'Buku', 'priority' => 'Biasa', 'details' => [['print_type' => 'Buku']]])->assertSessionHasNoErrors();
        $order = Order::firstOrFail();
        $this->put('/invoices/'.$order->id, [
            'due_date' => now()->addWeek()->toDateString(),
            'items' => [['item_type' => 'Cetak', 'description' => 'Buku', 'qty' => 1, 'unit_price' => 10000]],
            'calculation' => ['rows' => [['nama' => '', 'satuan' => '', 'qty' => 1, 'harga' => 0]], 'mode' => 'persen', 'nilai' => 25],
        ])->assertSessionHasNoErrors();
        $this->assertSame(10000, (int) $order->fresh()->total);
    }

    public function test_finance_report_dates_are_validated_before_parsing(): void
    {
        $this->getJson('/finance?period=custom&from=not-a-date&to=2026-12-05')->assertUnprocessable()->assertJsonValidationErrors('from');
        $this->getJson('/finance/export?from=not-a-date')->assertUnprocessable()->assertJsonValidationErrors('from');
    }
}
