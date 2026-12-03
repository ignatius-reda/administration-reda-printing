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
}
