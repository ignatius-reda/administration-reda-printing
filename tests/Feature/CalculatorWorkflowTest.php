<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Quote;
use App\Models\RatePreset;
use App\Models\User;
use Database\Seeders\RedaPrintingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalculatorWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RedaPrintingSeeder::class);
        $this->actingAs(User::factory()->create());
    }

    public function test_can_manage_papers_presets_and_calculate_lengkap_and_ongkos_quotes(): void
    {
        $this->get('/calculator')->assertOk();

        // Paper CRUD
        $this->post('/calculator/papers', [
            'name' => 'HVS 70gr Plano',
            'length_cm' => 109,
            'width_cm' => 79,
            'gsm' => 70,
            'price_per_kg' => 15500,
        ])->assertRedirect();
        $this->assertDatabaseHas('papers', ['name' => 'HVS 70gr Plano']);

        // Preset default replacement
        $this->post('/calculator/presets', [
            'name' => 'Preset 1',
            'mode' => 'lengkap',
            'is_default' => true,
            'config_json' => ['persen' => 20],
        ])->assertRedirect();

        $this->post('/calculator/presets', [
            'name' => 'Preset 2',
            'mode' => 'lengkap',
            'is_default' => true,
            'config_json' => ['persen' => 30],
        ])->assertRedirect();

        $this->assertFalse((bool) RatePreset::query()->where('name', 'Preset 1')->value('is_default'));
        $this->assertTrue((bool) RatePreset::query()->where('name', 'Preset 2')->value('is_default'));

        // Save ongkos quote & convert to SPK
        $this->post('/calculator/quotes', [
            'mode' => 'ongkos',
            'nama' => 'Cetak Majalah Broker',
            'pelanggan' => 'CV Mitra',
            'satuan' => 'eks',
            'persen' => 20,
            'diskon' => 0,
            'bulat' => 100,
            'fields' => ['druk' => 20, 'berat' => 0, 'potong' => 1000],
            'plats' => [
                ['oplah' => 2000, 'plat' => 4, 'set' => 2, 'harga' => 37000, 'cetak' => 60000, 'lipat' => 0, 'tarif' => 10, 'owner' => 'reda'],
            ],
        ])->assertRedirect();

        $quote = Quote::query()->firstOrFail();
        $this->assertSame('Cetak Majalah Broker', $quote->job_name);
        $this->assertGreaterThan(0, $quote->total_price);

        // Convert quote to SPK
        $this->post("/calculator/quotes/{$quote->id}/to-spk")->assertRedirect();
        $order = Order::query()->firstOrFail();
        $this->assertSame('INV-RPE/120', $order->job_no);
        $this->assertSame('broker', $order->segment);
    }

    public function test_quote_uses_a_separate_divisor_for_inner_plates_only(): void
    {
        $payload = [
            'mode' => 'lengkap',
            'nama' => 'Buku 100 halaman',
            'satuan' => 'buku',
            'oplah' => 500,
            'fields' => [
                'halaman' => 100,
                'perLembar' => 16,
                'bahan' => 550,
                'up' => 2,
                'plat' => 2,
                'hargaPlat' => 37000,
                'cetak' => 60000,
                'druk' => 20,
                'pengurang' => 100,
            ],
            'isi' => ['panjang' => 109, 'lebar' => 79, 'gsm' => 70, 'harga' => 15500],
        ];

        $this->post('/calculator/quotes', $payload)->assertSessionHasNoErrors();
        $quote = Quote::query()->firstOrFail();
        $legacyLines = collect($quote->result_json['lines'])->keyBy('name');
        $this->assertEquals(462500, $legacyLines->get('Plat isi')['total']);

        $payload['fields']['perLembarPlat'] = 8;
        $this->put("/calculator/quotes/{$quote->id}", $payload)->assertSessionHasNoErrors();
        $quote->refresh();
        $updatedLines = collect($quote->result_json['lines'])->keyBy('name');
        $this->assertSame(8, $quote->payload_json['fields']['perLembarPlat']);
        $this->assertEquals(25, $updatedLines->get('Plat isi')['qty']);
        $this->assertEquals(925000, $updatedLines->get('Plat isi')['total']);
        $this->assertSame($legacyLines->except('Plat isi')->all(), $updatedLines->except('Plat isi')->all());

        $payload['fields']['perLembarPlat'] = 0;
        $this->put("/calculator/quotes/{$quote->id}", $payload)->assertSessionHasNoErrors();
        $this->assertSame($legacyLines->values()->all(), $quote->refresh()->result_json['lines']);
    }

    public function test_can_convert_ongkos_quote_to_clean_itemized_invoice_and_pdf_without_margin_leak(): void
    {
        // Exact scenario from reference PDF: UDIN - CETAK BOX NATAL (1.640.000)
        $this->post('/calculator/quotes', [
            'mode' => 'ongkos',
            'nama' => 'CETAK BOX NATAL',
            'pelanggan' => 'UDIN',
            'telepon' => '081200001111',
            'satuan' => 'eksemplar',
            'persen' => 0,
            'diskon' => 0,
            'bulat' => 0,
            'fields' => ['druk' => 20, 'berat' => 0, 'potong' => 0],
            'plats' => [
                ['nama' => 'BOX NATAL MERAH', 'oplah' => 10000, 'plat' => 4, 'set' => 1, 'harga' => 0, 'cetak' => 75000, 'lipat' => 0, 'tarif' => 0, 'owner' => 'customer'],
                ['nama' => 'BOX NATAL KUNING', 'oplah' => 5000, 'plat' => 4, 'set' => 1, 'harga' => 0, 'cetak' => 75000, 'lipat' => 0, 'tarif' => 0, 'owner' => 'customer'],
            ],
        ])->assertRedirect();

        $quote = Quote::query()->where('job_name', 'CETAK BOX NATAL')->firstOrFail();
        $this->assertSame(1640000, (int) $quote->total_price);

        // Direct Quote PDF
        $this->get("/calculator/quotes/{$quote->id}/pdf")->assertOk();

        // Convert to Invoice
        $response = $this->post("/calculator/quotes/{$quote->id}/to-invoice");
        $order = Order::query()->where('title', 'CETAK BOX NATAL')->firstOrFail();
        $response->assertRedirect("/invoices/{$order->id}");

        $this->assertSame('broker', $order->segment);
        $this->assertSame(0, $order->details()->count());
        $this->assertSame(1640000, (int) $order->total);
        $this->assertSame(15000, (int) $order->quantity_count);

        // 6 clean items: 2 customer-supplied model info + 2 ongkos cetak + 2 druk (no Rp0 Lipat/Potong/Margin)
        $items = $order->invoiceItems()->orderBy('line_no')->get();
        $this->assertCount(6, $items);
        $this->assertSame('Model', $items[0]->item_type);
        $this->assertSame('Model 1 — BOX NATAL MERAH', $items[0]->description);
        $this->assertStringContainsString('disediakan customer', (string) $items[0]->formula_text);
        $this->assertSame(300000, (int) $items[1]->subtotal);
        $this->assertSame('Druk', $items[2]->item_type);
        $this->assertSame(720000, (int) $items[2]->subtotal);
        $this->assertStringContainsString('9.000 × 4 plat × Rp 20', (string) $items[2]->formula_text);
        $this->assertSame('Model 2 — BOX NATAL KUNING', $items[3]->description);
        $this->assertSame(300000, (int) $items[4]->subtotal);
        $this->assertSame(320000, (int) $items[5]->subtotal);

        $this->get("/jobs/{$order->id}/pdf/invoice")->assertOk();

        // Edge case: ongkos quote with 10% margin must not expose a "Margin" line to customer
        $this->post('/calculator/quotes', [
            'mode' => 'ongkos',
            'nama' => 'Cetak Dengan Margin',
            'pelanggan' => 'CV Rahasia',
            'satuan' => 'lembar',
            'persen' => 10,
            'diskon' => 0,
            'bulat' => 0,
            'fields' => ['druk' => 20, 'berat' => 0, 'potong' => 0],
            'plats' => [
                ['nama' => 'ISI', 'oplah' => 2000, 'plat' => 4, 'set' => 1, 'harga' => 0, 'cetak' => 50000, 'lipat' => 0, 'tarif' => 0, 'owner' => 'customer'],
            ],
        ])->assertRedirect();

        $marginQuote = Quote::query()->where('job_name', 'Cetak Dengan Margin')->firstOrFail();
        $this->post("/calculator/quotes/{$marginQuote->id}/to-invoice")->assertRedirect();

        $marginOrder = Order::query()->where('title', 'Cetak Dengan Margin')->firstOrFail();
        // Base biaya = (4*50.000) + (4*1.000*20) = 280.000; +10% margin = 308.000
        $this->assertSame(308000, (int) $marginOrder->total);
        $this->assertSame(280000, (int) $marginOrder->material_cost);
        $this->assertSame(28000, (int) $marginOrder->margin);
        foreach ($marginOrder->invoiceItems as $it) {
            $this->assertStringNotContainsStringIgnoringCase('margin', $it->description);
        }
    }
}
