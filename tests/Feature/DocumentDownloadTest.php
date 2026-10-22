<?php

namespace Tests\Feature;

use App\Enums\DocumentType;
use App\Models\Document;
use App\Support\AccessMatrix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * QA (2026-10-22): «Müqavilələr və sənədlər»dəki «Yüklə» public disk URL-ini
 * açırdı — linki olan hər kəs müqaviləni avtorizasiyasız yükləyə bilərdi.
 * İndi panel yükləməsi `documents.download` marşrutundan, policy ilə gedir.
 */
class DocumentDownloadTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $studio;

    private Document $contract;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::disk('public')->put('documents/muqavile.pdf', '%PDF-1.4 müqavilə');

        $this->studio = StudioWorld::make('docdl');
        $this->contract = Document::create([
            'project_id' => $this->studio->project->id,
            'type' => DocumentType::Contract->value,
            'title' => 'Müqavilə №7',
            'file_path' => 'documents/muqavile.pdf',
            'visible_to_client' => false,
        ]);
    }

    protected function tearDown(): void
    {
        AccessMatrix::flushCache();

        parent::tearDown();
    }

    public function test_the_accountant_downloads_a_contract_through_the_authorized_route(): void
    {
        $response = $this->actingAs($this->studio->user('accountant'))
            ->get(route('documents.download', $this->contract));

        $response->assertOk();
        $this->assertSame('%PDF-1.4 müqavilə', $response->streamedContent());
        // Ad UTF-8 ilə (RFC 5987, `filename*=`) gedir.
        $this->assertStringContainsString(rawurlencode('Müqavilə №7.pdf'), (string) $response->headers->get('content-disposition'));
    }

    public function test_a_designer_without_payments_access_is_refused(): void
    {
        $this->actingAs($this->studio->user('designer'))
            ->get(route('documents.download', $this->contract))
            ->assertForbidden();
    }

    public function test_a_guest_is_sent_to_login_and_a_missing_file_is_a_404(): void
    {
        $this->get(route('documents.download', $this->contract))->assertRedirect();

        $this->contract->update(['file_path' => 'documents/yoxdur.pdf']);
        $this->actingAs($this->studio->user('owner'))
            ->get(route('documents.download', $this->contract))
            ->assertNotFound();
    }
}
