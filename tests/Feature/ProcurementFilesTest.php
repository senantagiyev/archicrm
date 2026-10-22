<?php

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Enums\ProcurementFileStatus;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Pages\EditProject;
use App\Filament\Resources\ProjectResource\RelationManagers\ProcurementFilesRelationManager;
use App\Models\ProcurementFile;
use App\Models\User;
use App\Notifications\ApprovalRequested;
use App\Services\Approvals\ApprovalService;
use App\Services\Portal\ClientOverviewService;
use App\Services\Procurement\ProcurementFileService;
use App\Services\Projects\ProjectOverviewService;
use App\Support\AccessMatrix;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Features\SupportRedirects\SupportRedirects;
use Livewire\Livewire;
use RuntimeException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * Fayl əsaslı komplektasiya (sahibkar, 2026-10-22, bənd 9): panelin
 * «Komplektasiya» tabı + portalın «Komplektasiya» bölməsi.
 */
class ProcurementFilesTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $studio;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->studio = StudioWorld::make('komplekt');
    }

    protected function tearDown(): void
    {
        AccessMatrix::flushCache();

        parent::tearDown();
    }

    // ═══════════════════════ PANEL ═══════════════════════

    public function test_staff_uploads_excel_and_pdf_as_a_draft_on_a_private_disk(): void
    {
        $this->asStaff('procurement');

        $this->relationManager()
            ->callTableAction('create', data: [
                'title' => 'Mətbəx komplektasiyası',
                'files' => [
                    UploadedFile::fake()->createWithContent('metbex.xlsx', 'excel-test-content'),
                    UploadedFile::fake()->createWithContent('metbex.pdf', '%PDF-1.4 komplekt'),
                ],
                'note' => 'İlkin siyahı',
            ])
            ->assertHasNoTableActionErrors();

        $file = $this->inStudio(fn () => ProcurementFile::where('title', 'Mətbəx komplektasiyası')->with('currentVersion')->firstOrFail());

        $this->assertSame(ProcurementFileStatus::Draft, $file->status);
        $this->assertSame(1, $file->currentVersion->version_number);
        $this->assertSame(['metbex.xlsx', 'metbex.pdf'], collect($file->currentVersion->files())->pluck('name')->all());
        $this->assertNull($file->sent_version_id);

        foreach ($file->currentVersion->files() as $attachment) {
            Storage::disk('local')->assertExists($attachment['path']);
        }
    }

    public function test_a_disallowed_file_type_is_rejected(): void
    {
        $this->asStaff('procurement');

        $this->relationManager()
            ->callTableAction('create', data: [
                'title' => 'Səhv fayl',
                'files' => [UploadedFile::fake()->createWithContent('plan.docx', 'word')],
            ])
            ->assertHasTableActionErrors(['files']);

        $this->assertSame(0, $this->inStudio(fn () => ProcurementFile::count()));
    }

    public function test_sending_to_the_client_notifies_and_opens_the_current_version(): void
    {
        Notification::fake();
        $this->asStaff('procurement');
        $file = $this->draftFile();

        $this->relationManager()
            ->callTableAction('send', $file, data: ['note' => 'Zəhmət olmasa baxın'])
            ->assertHasNoTableActionErrors();

        $file->refresh();
        $this->assertSame(ProcurementFileStatus::Sent, $file->status);
        $this->assertSame($file->current_version_id, $file->sent_version_id);
        $this->assertNotNull($file->sent_at);

        $approval = $file->approvals()->sole();
        $this->assertSame(ApprovalStatus::Pending, $approval->status);
        $this->assertSame('Zəhmət olmasa baxın', $approval->note);

        Notification::assertSentTo($this->studio->portalUser, ApprovalRequested::class);
        Notification::assertNotSentTo($this->studio->secondPortalUser, ApprovalRequested::class);
    }

    public function test_a_mail_failure_does_not_break_sending(): void
    {
        Mail::extend('broken', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new RuntimeException('550 Too many emails per second.');
            }

            public function __toString(): string
            {
                return 'broken://';
            }
        });
        config(['mail.default' => 'broken', 'mail.mailers.broken' => ['transport' => 'broken']]);

        $owner = $this->asStaff('owner');
        $file = $this->draftFile();

        $approval = app(ProcurementFileService::class)->send($file, $owner);

        $this->assertSame(ProcurementFileStatus::Sent, $file->fresh()->status);
        $this->assertSame(ApprovalStatus::Pending, $approval->fresh()->status);
        $this->assertTrue($this->studio->portalUser->notifications()->where('type', ApprovalRequested::class)->exists());
    }

    // ═══════════════════════ MÜŞTƏRİ QƏRARI ═══════════════════════

    public function test_the_client_approves_from_the_portal(): void
    {
        $file = $this->sentFile();
        $approval = $file->approvals()->sole();

        $this->asClient()
            ->from(route('portal.procurement', $this->studio->project))
            ->post(route('portal.approvals.decide', $approval), ['decision' => 'approve'])
            ->assertRedirect(route('portal.procurement', $this->studio->project));

        $this->assertSame(ProcurementFileStatus::Approved, $file->fresh()->status);
        $this->assertSame(ApprovalStatus::Approved, $approval->fresh()->status);
        $this->assertSame($this->studio->portalUser->id, $approval->fresh()->client_user_id);

        // Qərar bir dəfə verilir.
        $this->asClient()
            ->post(route('portal.approvals.decide', $approval), ['decision' => 'reject', 'comment' => 'Fikrimi dəyişdim'])
            ->assertForbidden();
    }

    public function test_requesting_changes_requires_a_comment(): void
    {
        $file = $this->sentFile();
        $approval = $file->approvals()->sole();

        $this->asClient()
            ->post(route('portal.approvals.decide', $approval), ['decision' => 'reject', 'comment' => ''])
            ->assertSessionHasErrors('comment');

        $this->assertSame(ProcurementFileStatus::Sent, $file->fresh()->status);

        $this->asClient()
            ->post(route('portal.approvals.decide', $approval), ['decision' => 'reject', 'comment' => 'Divanın rəngi başqa olsun'])
            ->assertRedirect();

        $file->refresh();
        $this->assertSame(ProcurementFileStatus::ChangesRequested, $file->status);
        $this->assertSame('Divanın rəngi başqa olsun', $file->latestDecision()?->comment);
    }

    public function test_staff_see_the_clients_answer_and_history_and_the_next_step_in_the_overview(): void
    {
        $file = $this->sentFile();
        app(ApprovalService::class)
            ->decide($file->approvals()->sole(), false, 'Qiymətləri yeniləyin', $this->studio->portalUser);

        $pm = $this->asStaff('project_manager');

        $this->relationManager()
            ->assertSee('Düzəliş: Qiymətləri yeniləyin')
            ->assertTableActionVisible('history', $file);

        $card = view('filament.procurement-files.card', [
            'file' => $file->fresh()->load(['versions.uploadedBy', 'sentVersion', 'currentVersion']),
            'history' => app(ProcurementFileService::class)->history($file->fresh()),
            'decision' => $file->fresh()->latestDecision(),
        ])->render();

        $this->assertStringContainsString('Müştəri düzəliş tələb etdi', $card);
        $this->assertStringContainsString('Qiymətləri yeniləyin', $card);
        $this->assertStringContainsString('Müştəriyə göndərildi', $card);

        $actions = collect(app(ProjectOverviewService::class)->pendingActions($this->studio->project, $pm));
        $this->assertTrue($actions->contains(fn (array $a) => $a['key'] === 'procurement-file-'.$file->id));
    }

    public function test_a_pending_file_is_in_the_clients_overview(): void
    {
        $file = $this->sentFile();

        $actions = collect(app(ClientOverviewService::class)->pendingActions($this->studio->project->fresh()));
        $item = $actions->firstWhere('key', 'approval-'.$file->approvals()->sole()->id);

        $this->assertNotNull($item, 'Cavab gözləyən komplektasiya faylı müştərinin icmalında olmalıdır.');
        $this->assertSame('Mətbəx', $item['title']);
        $this->assertStringContainsString('#procurement-file-'.$file->id, $item['url']);
    }

    // ═══════════════════════ STATUS KEÇİDLƏRİ ═══════════════════════

    public function test_transitions_are_enforced_on_the_server(): void
    {
        $file = $this->draftFile();
        $service = app(ProcurementFileService::class);

        // Qaralama birbaşa «Sifariş edildi» ola bilməz — nə servisdən, nə birbaşa update-dən.
        $this->assertThrows(fn () => $service->markOrdered($file), InvalidArgumentException::class);
        $this->assertThrows(fn () => $file->fresh()->forceFill(['status' => ProcurementFileStatus::Delivered])->save(), InvalidArgumentException::class);
        $this->assertSame(ProcurementFileStatus::Draft, $file->fresh()->status);

        $file = $this->sentFile($file);
        $this->assertThrows(fn () => $service->markOrdered($file->fresh()), InvalidArgumentException::class);

        app(ApprovalService::class)->decide($file->approvals()->sole(), true, null, $this->studio->portalUser);

        // Razılaşdırılmış faylın versiyası dəyişmir.
        $this->assertThrows(fn () => $service->addVersion($file->fresh(), ['x.pdf'], [], $this->studio->user('owner')), InvalidArgumentException::class);

        $service->markOrdered($file->fresh());
        $service->markDelivered($file->fresh());
        $this->assertSame(ProcurementFileStatus::Delivered, $file->fresh()->status);
        $this->assertNotNull($file->fresh()->delivered_at);

        // Çatdırılmış fayl ləğv olunmur, silinmir.
        $this->assertThrows(fn () => $service->cancel($file->fresh(), 'səbəb'), InvalidArgumentException::class);
        $this->assertThrows(fn () => $file->fresh()->delete(), InvalidArgumentException::class);
    }

    public function test_cancelling_withdraws_the_pending_request_and_needs_a_reason(): void
    {
        $file = $this->sentFile();
        $service = app(ProcurementFileService::class);

        $this->assertThrows(fn () => $service->cancel($file->fresh(), ' '), InvalidArgumentException::class);

        $service->cancel($file->fresh(), 'Müştəri layihəni dayandırdı');

        $file->refresh();
        $this->assertSame(ProcurementFileStatus::Cancelled, $file->status);
        $this->assertSame('Müştəri layihəni dayandırdı', $file->cancel_reason);
        $this->assertSame(ApprovalStatus::Draft, $file->approvals()->sole()->status);
        $this->assertThrows(fn () => $service->send($file, $this->studio->user('owner')), InvalidArgumentException::class);

        // Geri çəkilmiş sorğu üzrə müştəri artıq qərar verə bilmir.
        $this->asClient()
            ->post(route('portal.approvals.decide', $file->approvals()->sole()), ['decision' => 'approve'])
            ->assertForbidden();
    }

    public function test_the_ordered_and_delivered_buttons_follow_the_status(): void
    {
        $file = $this->sentFile();
        $this->asStaff('procurement');

        $this->relationManager()
            ->assertTableActionHidden('markOrdered', $file)
            ->assertTableActionVisible('newVersion', $file);

        app(ApprovalService::class)->decide($file->approvals()->sole(), true, null, $this->studio->portalUser);

        $this->relationManager()
            ->assertTableActionVisible('markOrdered', $file)
            ->assertTableActionHidden('newVersion', $file)
            ->callTableAction('markOrdered', $file);

        $this->assertSame(ProcurementFileStatus::Ordered, $file->fresh()->status);
    }

    // ═══════════════════════ PORTAL GÖRÜNÜRLÜYÜ ═══════════════════════

    public function test_unsent_entries_and_unsent_versions_are_invisible_to_the_client(): void
    {
        $draft = $this->draftFile('Daxili qaralama');
        $sent = $this->sentFile();
        $v1 = $sent->sent_version_id;

        $v2 = $this->inStudio(fn () => app(ProcurementFileService::class)
            ->addVersion($sent->fresh(), [$this->storeFile('v2.pdf')], [], $this->studio->user('owner')));

        $this->asClient()
            ->get(route('portal.procurement', $this->studio->project))
            ->assertOk()
            ->assertSee('Mətbəx')
            ->assertDontSee('Daxili qaralama')
            ->assertSee(route('portal.procurement.download', [$this->studio->project->id, $sent->id, $v1, 0]), false)
            ->assertDontSee(route('portal.procurement.download', [$this->studio->project->id, $sent->id, $v2->id, 0]), false);

        $this->asClient()
            ->get(route('portal.procurement.download', [$this->studio->project->id, $draft->id, $draft->current_version_id, 0]))
            ->assertNotFound();

        $this->asClient()
            ->get(route('portal.procurement.download', [$this->studio->project->id, $sent->id, $v2->id, 0]))
            ->assertNotFound();
    }

    public function test_the_client_downloads_the_sent_file_through_the_authorized_route(): void
    {
        $file = $this->sentFile();

        $response = $this->asClient()
            ->get(route('portal.procurement.download', [$this->studio->project->id, $file->id, $file->sent_version_id, 0]));

        $response->assertOk();
        $this->assertSame('%PDF-1.4 komplekt', $response->streamedContent());
        $this->assertStringContainsString('attachment', (string) $response->headers->get('content-disposition'));

        // Fayl qapalı diskdədir — public disk URL-i yoxdur.
        $this->assertStringStartsWith(ProcurementFileService::DIRECTORY.'/', $file->sentVersion->files()[0]['path']);

        $this->asClient()
            ->get(route('portal.procurement.download', [$this->studio->project->id, $file->id, $file->sent_version_id, 9]))
            ->assertNotFound();
    }

    public function test_a_client_of_another_project_gets_404(): void
    {
        $file = $this->sentFile();
        $approval = $file->approvals()->sole();

        $other = $this->actingAs($this->studio->secondPortalUser, 'customer');

        $other->get(route('portal.procurement', $this->studio->project))->assertNotFound();
        $other->get(route('portal.procurement.download', [$this->studio->project->id, $file->id, $file->sent_version_id, 0]))->assertNotFound();
        $other->post(route('portal.approvals.decide', $approval), ['decision' => 'approve'])->assertNotFound();

        // Öz layihəsinin URL-i ilə yad faylı da ala bilməz.
        $this->asClient()
            ->get(route('portal.procurement', $this->studio->otherProject))
            ->assertNotFound();

        $this->assertSame(ProcurementFileStatus::Sent, $file->fresh()->status);
    }

    public function test_the_old_export_link_redirects_and_guests_are_sent_to_login(): void
    {
        $this->get(route('portal.procurement', $this->studio->project))->assertRedirect(route('portal.login'));

        $this->asClient()
            ->get(route('portal.procurement.export', $this->studio->project))
            ->assertRedirect(route('portal.procurement', $this->studio->project));
    }

    public function test_the_staff_download_route_checks_the_policy(): void
    {
        $file = $this->draftFile();
        $url = route('procurement-files.download', [$file->current_version_id, 0]);

        $this->asStaff('designer');
        $this->get($url)->assertOk();

        // Vizualizator: Komplektasiya = Yoxdur.
        $this->asStaff('visualizer');
        $this->get($url)->assertForbidden();
    }

    public function test_the_project_card_tab_key_is_kept(): void
    {
        $this->assertSame(ProcurementFilesRelationManager::class, ProjectResource::getRelations()['procurement']);
    }

    // ═══════════════════════ Köməkçilər ═══════════════════════

    private function draftFile(string $title = 'Mətbəx'): ProcurementFile
    {
        return $this->inStudio(fn () => app(ProcurementFileService::class)->create($this->studio->project, [
            'title' => $title,
            'files' => [$this->storeFile(str($title)->slug().'.pdf')],
        ], $this->studio->user('procurement'))->load('currentVersion'));
    }

    private function sentFile(?ProcurementFile $file = null): ProcurementFile
    {
        $file ??= $this->draftFile();

        $this->inStudio(fn () => app(ProcurementFileService::class)->send($file->fresh(), $this->studio->user('procurement')));

        return $this->inStudio(fn () => $file->fresh()->load('sentVersion'));
    }

    private function storeFile(string $name): string
    {
        $path = ProcurementFileService::DIRECTORY.'/'.$name;
        Storage::disk('local')->put($path, '%PDF-1.4 komplekt');

        return $path;
    }

    private function relationManager()
    {
        return Livewire::test(ProcurementFilesRelationManager::class, [
            'ownerRecord' => $this->studio->project,
            'pageClass' => EditProject::class,
        ]);
    }

    private function asClient(): static
    {
        return $this->actingAs($this->studio->portalUser, 'customer');
    }

    private function inStudio(callable $callback): mixed
    {
        return value($callback);
    }

    private function asStaff(string $role): User
    {
        $user = $this->studio->user($role)->fresh();

        $this->flushSession();
        while (SupportRedirects::$redirectorCacheStack !== []) {
            app()->instance('redirect', array_pop(SupportRedirects::$redirectorCacheStack));
        }

        AccessMatrix::flushCache();
        $this->actingAs($user);
        Filament::setCurrentPanel('app');

        return $user;
    }
}
