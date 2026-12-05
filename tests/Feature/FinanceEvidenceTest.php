<?php

namespace Tests\Feature;

use App\Models\FinanceAccount;
use App\Models\FinanceEntry;
use App\Models\User;
use Database\Seeders\RedaPrintingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FinanceEvidenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(RedaPrintingSeeder::class);
        $this->actingAs(User::factory()->create());
    }

    private function payload(UploadedFile $file): array
    {
        return [
            'kind' => 'EXPENSE',
            'entry_date' => now('Asia/Jakarta')->toDateString(),
            'account_id' => FinanceAccount::firstOrFail()->id,
            'description' => 'Bukti pengeluaran',
            'amount' => 10000,
            'evidence' => $file,
        ];
    }

    public function test_evidence_is_private_and_only_downloadable_when_authenticated(): void
    {
        $file = UploadedFile::fake()->image('receipt.jpg');
        $contents = file_get_contents($file->getRealPath());
        $this->post('/finance/entries', $this->payload($file))->assertSessionHasNoErrors();
        $entry = FinanceEntry::firstOrFail();
        Storage::disk('local')->assertExists($entry->evidence_path);
        Storage::disk('public')->assertMissing($entry->evidence_path);
        $this->assertNotSame('finance-evidence/receipt.jpg', $entry->evidence_path);

        $url = route('finance.entries.evidence', $entry, false);
        $this->get($url)->assertDownload('bukti-'.$entry->id.'.jpg')->assertStreamedContent($contents);
        $this->get('/finance')->assertInertia(fn (Assert $page) => $page->where('report.transactions.0.evidence_url', $url));

        $this->post('/logout');
        $this->get($url)->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get($url)->assertDownload('bukti-'.$entry->id.'.jpg')->assertStreamedContent($contents);
        $this->get('/storage/'.$entry->evidence_path)->assertNotFound();
    }

    public function test_spoofed_extensions_contents_and_oversized_uploads_are_rejected(): void
    {
        $spoofPath = tempnam(sys_get_temp_dir(), 'reda-spoof-');
        file_put_contents($spoofPath, '<?php echo "not an image";');
        $files = [
            new UploadedFile($spoofPath, 'receipt.jpg', 'image/jpeg', null, true),
            UploadedFile::fake()->image('receipt.php'),
            UploadedFile::fake()->image('receipt.jpg')->size(4097),
        ];
        try {
            foreach ($files as $file) {
                $this->post('/finance/entries', $this->payload($file))->assertSessionHasErrors('evidence');
            }
        } finally {
            unlink($spoofPath);
        }
        $this->assertDatabaseCount('finance_entries', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_attachment_is_removed_if_the_database_write_fails(): void
    {
        FinanceEntry::creating(function () {
            throw new \RuntimeException('Simulated write failure');
        });
        try {
            $this->post('/finance/entries', $this->payload(UploadedFile::fake()->image('receipt.jpg')))->assertStatus(500);
            $this->assertSame([], Storage::disk('local')->allFiles());
            $this->assertDatabaseCount('finance_entries', 0);
        } finally {
            FinanceEntry::flushEventListeners();
        }
    }
}
