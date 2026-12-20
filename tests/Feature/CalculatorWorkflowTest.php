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

    public function test_complete_quote_uses_set_material_for_bending_and_wrapping(): void
    {
        $this->post('/calculator/quotes', [
            'mode' => 'lengkap',
            'nama' => 'Kertas isi per rim',
            'satuan' => 'buku',
            'oplah' => 38000,
            'fields' => [
                'bahan' => 38500,
                'halaman' => 5,
                'perLembar' => 4,
                'perLembarPlat' => 2,
                'up' => 2,
                'plat' => 2,
                'hargaPlat' => 37000,
                'cetak' => 80000,
                'druk' => 30,
                'pengurang' => 1000,
                'faktor' => 2,
                'tarifLipat' => 10,
                'tetap' => 150000,
                'tinggi' => 2,
                'tinggiWrap' => 5,
                'tebal' => 3,
                'bending' => 4,
                'wrapping' => 2,
            ],
            'isi' => ['panjang' => 109, 'lebar' => 79, 'gsm' => 80, 'harga' => 17000],
        ])->assertSessionHasNoErrors();

        $quote = Quote::query()->firstOrFail();
        $lines = collect($quote->result_json['lines'])->keyBy('name');
        $paper = $lines->get('Kertas isi (rim)');
        $this->assertSame(48.125, $paper['qty']);
        $this->assertEquals(585548, $paper['rate']);
        $this->assertEquals(28179497.5, $paper['total']);
        $this->assertEquals(185000, $lines->get('Plat isi')['total']);
        $this->assertEquals(400000, $lines->get('Cetak isi')['total']);
        $this->assertEquals(5625000, $lines->get('Druk isi')['total']);
        $this->assertEquals(1052500, $lines->get('Lipat')['total']);
        $this->assertEquals(526250, $lines->get('Komplit')['total']);
        $this->assertEquals(924000, $lines->get('Bending')['total']);
        $this->assertEquals(1155000, $lines->get('Wrapping')['total']);
        $this->assertSame(38047248, (int) $quote->total_cost);
    }

    public function test_plate_divisor_changes_inner_plate_printing_and_druk_costs(): void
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
        $this->assertEquals(1500000, $updatedLines->get('Cetak isi')['total']);
        $this->assertEquals(225000, $updatedLines->get('Druk isi')['total']);
        $plateCosts = ['Plat isi', 'Cetak isi', 'Druk isi'];
        $this->assertSame($legacyLines->except($plateCosts)->all(), $updatedLines->except($plateCosts)->all());

        $payload['fields']['perLembarPlat'] = 0;
        $this->put("/calculator/quotes/{$quote->id}", $payload)->assertSessionHasNoErrors();
        $this->assertSame($legacyLines->values()->all(), $quote->refresh()->result_json['lines']);
    }

    public function test_complete_quote_accepts_fractional_keteran_below_one(): void
    {
        $payload = [
            'mode' => 'lengkap',
            'nama' => 'Satu halaman isi',
            'satuan' => 'buku',
            'oplah' => 2000,
            'fields' => [
                'halaman' => 1,
                'perLembar' => 2,
                'perLembarPlat' => 4,
                'bahan' => 2200,
                'up' => 2,
                'plat' => 2,
                'hargaPlat' => 37000,
                'cetak' => 80000,
                'druk' => 20,
                'pengurang' => 1000,
                'platCover' => 1,
                'hargaPlatCover' => 37000,
            ],
            'isi' => ['panjang' => 109, 'lebar' => 79, 'gsm' => 80, 'harga' => 17000],
        ];

        $this->post('/calculator/quotes', $payload)->assertSessionHasNoErrors();
        $quote = Quote::query()->firstOrFail();
        $lines = collect($quote->result_json['lines'])->keyBy('name');
        $this->assertEquals(1.1, $lines['Kertas isi (rim)']['qty']);
        $this->assertEquals(18500, $lines['Plat isi']['total']);
        $this->assertEquals(40000, $lines['Cetak isi']['total']);
        $this->assertEquals(1000, $lines['Druk isi']['total']);

        $payload['fields']['pengurang'] = 1200;
        $this->put("/calculator/quotes/{$quote->id}", $payload)->assertSessionHasNoErrors();
        $this->assertNotContains('Druk isi', array_column($quote->refresh()->result_json['lines'], 'name'));

        $payload['fields']['halaman'] = 0;
        $this->put("/calculator/quotes/{$quote->id}", $payload)->assertSessionHasNoErrors();
        $this->assertSame(['Plat cover'], array_column($quote->refresh()->result_json['lines'], 'name'));
    }

    public function test_ongkos_quote_shares_fold_threshold_and_invoices_the_saved_cost(): void
    {
        $this->post('/calculator/quotes', [
            'mode' => 'ongkos',
            'nama' => 'Ongkos lipat dua komponen',
            'satuan' => 'eks',
            'fields' => ['druk' => 20, 'berat' => 15, 'potong' => 1000],
            'plats' => [
                ['oplah' => 2000, 'plat' => 2, 'set' => 5, 'harga' => 15000, 'cetak' => 50000, 'lipat' => 0, 'owner' => 'reda'],
                ['oplah' => 3000, 'plat' => 3, 'set' => 4, 'harga' => 33000, 'cetak' => 75000, 'lipat' => 1, 'tarif' => 10, 'owner' => 'customer'],
            ],
        ])->assertSessionHasNoErrors();

        $quote = Quote::query()->firstOrFail();
        $lines = collect($quote->result_json['lines']);
        $this->assertEquals(20000, $lines->firstWhere('name', 'Lipat 2')['total']);
        $this->assertSame([150000], $lines->where('name', 'Biaya tetap lipat')->pluck('total')->all());
        $this->assertSame(2415000, (int) $quote->total_price);
        $this->assertEquals(483, $quote->unit_price);

        $this->post("/calculator/quotes/{$quote->id}/to-invoice")->assertSessionHasNoErrors();
        $order = Order::query()->firstOrFail();
        $items = $order->invoiceItems()->get()->keyBy('description');
        $this->assertSame(20000, (int) $items['Lipat 2']->subtotal);
        $this->assertSame(150000, (int) $items['Biaya tetap lipat']->subtotal);
        $this->assertSame(2415000, (int) $order->total);
    }

    public function test_ongkos_per_component_matches_reference_quote_and_invoice(): void
    {
        $this->post('/calculator/quotes', [
            'mode' => 'ongkos',
            'ongkos_per_component' => true,
            'nama' => 'Acuan Ongkos Cetak',
            'satuan' => 'eks',
            'bulat' => 0,
            'plats' => [
                ['oplah' => 2000, 'unit_plat' => '1/1', 'plat' => 9, 'set' => 5, 'harga' => 15000, 'cetak' => 50000, 'owner' => 'reda',
                    'druk' => 20, 'lipat' => 2, 'tarif' => 12, 'berat' => 10, 'potong' => 1000, 'persen' => 30, 'diskon' => 50000],
                ['oplah' => 3000, 'unit_plat' => '2/1', 'set' => 4, 'harga' => 33000, 'cetak' => 75000, 'owner' => 'customer',
                    'druk' => 25, 'lipat' => 1, 'tarif' => 10, 'berat' => 5, 'potong' => 800, 'persen' => 10, 'diskon' => 100000],
            ],
        ])->assertSessionHasNoErrors();

        $quote = Quote::query()->firstOrFail();
        $components = collect($quote->result_json['components']);
        $this->assertEquals([10, 12], $components->pluck('plates')->all());
        $this->assertEquals([1010000, 1524000], $components->pluck('subtotal')->all());
        $this->assertEquals([1313000, 1676400], $components->pluck('total')->all());
        $this->assertEquals([1263000, 1576400], $components->pluck('net')->all());
        $this->assertSame(2839400, (int) $quote->total_price);
        $this->assertEquals(567.88, $quote->unit_price);

        $this->get("/calculator/quotes/{$quote->id}/pdf")->assertOk();
        $this->post("/calculator/quotes/{$quote->id}/to-invoice")->assertSessionHasNoErrors();
        $order = Order::query()->firstOrFail();
        $items = $order->invoiceItems()->get()->keyBy('description');
        $this->assertSame(2839400, (int) $order->total);
        $this->assertSame(150000, (int) $order->discount);
        $this->assertSame(2989400, (int) $items->sum('subtotal'));
        $this->assertSame(195000, (int) $items['Biaya tetap lipat']->subtotal);
        $this->assertSame(0, (int) $items['Model 2']->subtotal);
        $this->assertSame(660000, (int) $items['Druk 2']->subtotal);
        $this->assertEquals(27.5, $items['Druk 2']->unit_price);
        $this->assertSame(4400, (int) $items['Potong 2']->subtotal);
    }

    public function test_ongkos_per_component_keeps_blank_rows_and_checks_discount_for_the_whole_quote(): void
    {
        $payload = [
            'mode' => 'ongkos',
            'ongkos_per_component' => true,
            'nama' => 'Baris lipat dan potong kosong',
            'satuan' => 'eks',
            'persen' => 99,
            'fields' => ['druk' => 999, 'berat' => 10, 'potong' => 999],
            'plats' => [
                ['oplah' => 1000, 'unit_plat' => '6/2', 'set' => 1, 'cetak' => 100, 'persen' => 10, 'diskon' => 200000],
                ['oplah' => 1500, 'unit_plat' => '0/0', 'plat' => 2, 'set' => 1, 'cetak' => 100, 'lipat' => null, 'potong' => null],
                ['oplah' => 2000, 'unit_plat' => 'manual', 'plat' => 3, 'set' => 1, 'cetak' => 100, 'lipat' => 1, 'tarif' => 10,
                    'berat' => 5, 'potong' => 800],
            ],
        ];

        $this->post('/calculator/quotes', $payload)->assertSessionHasErrors('diskon');
        $payload['plats'][0]['diskon'] = 185380;
        $this->post('/calculator/quotes', $payload)->assertSessionHasNoErrors();
        $quote = Quote::query()->firstOrFail();
        $result = $quote->result_json;
        $this->assertEquals([8, 2, 3], array_column($result['components'], 'plates'));
        $lines = collect($result['lines'])->keyBy('name');
        $this->assertFalse($lines->has('Lipat 2'));
        $this->assertFalse($lines->has('Potong 2'));
        $this->assertEquals(15000, $lines['Lipat 3']['total']);
        $this->assertEquals(4000, $lines['Potong 3']['total']);
        $this->assertLessThan(0, $result['components'][0]['net']);
        $this->assertSame(0, (int) $quote->total_price);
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
