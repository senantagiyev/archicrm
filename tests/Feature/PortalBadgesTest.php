<?php

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Enums\DocumentType;
use App\Models\Approval;
use App\Models\ClientUser;
use App\Models\DiaryEntry;
use App\Models\Document;
use App\Models\ProcurementFile;
use App\Models\Project;
use App\Models\Setting;
use App\Notifications\AutomationAlert;
use App\Services\Brief\BriefBuilderService;
use App\Services\Brief\BriefService;
use App\Services\Design\MaterialService;
use App\Services\Portal\PortalBadges;
use App\Services\Procurement\ProcurementFileService;
use Database\Seeders\TranslationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * Portal naviqasiyasının rəqəm nişanları (sahibkar, 2026-10-22: «Sənədlər 3»).
 *
 * «Yeni» nişanı heyət müştəriyə nəsə açanda yaranır və müştəri həmin bölməni
 * açanda sönür; «gözləyən» nişanı (Razılaşdırmalar) yalnız bu müştərinin cavab
 * gözləyən sorğularını sayır. Yad müştərinin, qaralama və daxili elementlər
 * heç vaxt sayılmır.
 */
class PortalBadgesTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $studio;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        Notification::fake();
        $this->seed(TranslationSeeder::class);

        $this->studio = StudioWorld::make('badges');

        // Dünyanın ilkin məlumatı hesab yaradılandan ƏVVƏLdir (saniyə sərhədinə
        // düşməsin deyə hesab tarixi bir az irəli çəkilir) — yəni «yeni» deyil.
        // Heyətin sonrakı hər addımı bir dəqiqə sonra baş verir.
        foreach ([$this->studio->portalUser, $this->studio->secondPortalUser] as $user) {
            $user->forceFill(['created_at' => now()->addSecond()])->saveQuietly();
        }

        $this->travel(1)->minutes();
    }

    public function test_publishing_a_material_shows_a_files_badge_until_the_client_opens_files(): void
    {
        $overview = route('portal.projects.show', $this->studio->project);

        $html = $this->asClient()->get($overview)->assertOk()->getContent();
        $this->assertNull($this->tabBadge($html, 'files'));
        $this->assertNull($this->navBadge($html, 'projects'));

        $this->publishMaterial($this->studio->project, 'Plan həlli');

        $html = $this->asClient()->get($overview)->assertOk()->getContent();
        $this->assertSame('1', $this->tabBadge($html, 'files'));
        $this->assertSame('1', $this->navBadge($html, 'projects'));
        // Mobil yığcam menyu: nişan seçimin etiketinə əlavə olunur.
        $this->assertStringContainsString('4. Fayllar (1)</option>', $html);

        // Bölmənin özündə nişan artıq yoxdur.
        $html = $this->asClient()->get(route('portal.files', $this->studio->project))->assertOk()->getContent();
        $this->assertNull($this->tabBadge($html, 'files'));
        $this->assertNull($this->navBadge($html, 'projects'));
        $this->assertStringContainsString('4. Fayllar</option>', $html);

        // Yeni versiyanın dərci yenidən «yeni»dir.
        $this->travel(1)->minutes();
        $this->publishMaterial($this->studio->project, 'Vizual');

        $html = $this->asClient()->get($overview)->getContent();
        $this->assertSame('1', $this->tabBadge($html, 'files'));
    }

    public function test_an_internal_material_is_never_counted(): void
    {
        Storage::disk('public')->put('materials/internal.pdf', '%PDF-1.4');

        app(MaterialService::class)->create($this->studio->project, [
            'title' => 'Daxili eskiz', 'type' => 'layout',
            'files' => ['materials/internal.pdf'],
            'visibility' => MaterialService::VISIBILITY_INTERNAL,
        ], $this->studio->user('designer'));

        $html = $this->asClient()->get(route('portal.projects.show', $this->studio->project))->getContent();

        $this->assertNull($this->tabBadge($html, 'files'));
    }

    public function test_sending_a_procurement_file_shows_a_badge_and_opening_the_section_clears_it(): void
    {
        $service = app(ProcurementFileService::class);
        $draft = $this->procurementFile('Mətbəx');

        // Göndərilməmiş qaralama müştəriyə görünmür — sayılmır.
        $html = $this->asClient()->get(route('portal.projects.show', $this->studio->project))->getContent();
        $this->assertNull($this->tabBadge($html, 'procurement'));

        $service->send($draft->fresh(), $this->studio->user('procurement'));

        $html = $this->asClient()->get(route('portal.projects.show', $this->studio->project))->getContent();
        $this->assertSame('1', $this->tabBadge($html, 'procurement'));
        // Göndəriş həm də cavab gözləyən razılaşdırmadır: dünyanın smeta sorğusu + bu fayl.
        $this->assertSame('2', $this->navBadge($html, 'approvals'));
        $this->assertSame('2', $this->tabBadge($html, 'overview'));

        $this->asClient()->get(route('portal.procurement', $this->studio->project))->assertOk();

        $html = $this->asClient()->get(route('portal.projects.show', $this->studio->project))->getContent();
        $this->assertNull($this->tabBadge($html, 'procurement'));
        // Razılaşdırma baxmaqla sönmür — qərar gözləyir.
        $this->assertSame('2', $this->navBadge($html, 'approvals'));
    }

    public function test_a_client_visible_document_shows_a_documents_badge_until_the_hub_is_opened(): void
    {
        $hub = route('portal.approvals.all');

        $this->document($this->studio->project, 'Akt №1', true);
        $this->document($this->studio->project, 'Daxili smeta', false);

        $html = $this->asClient()->get($hub)->assertOk()->getContent();
        $this->assertSame('1', $this->navBadge($html, 'documents'));

        $this->asClient()->get(route('portal.documents.all'))->assertOk();

        $html = $this->asClient()->get($hub)->getContent();
        $this->assertNull($this->navBadge($html, 'documents'));

        // Daxili sənədin görünürlüyü sonradan açılır — o andan «yeni»dir.
        $this->travel(1)->minutes();
        $this->studio->internalDocument->update(['visible_to_client' => true]);

        $html = $this->asClient()->get($hub)->getContent();
        $this->assertSame('1', $this->navBadge($html, 'documents'));
    }

    public function test_approvals_count_only_this_clients_pending_requests(): void
    {
        // Yad müştərinin layihəsində iki cavab gözləyən sorğu.
        $this->approval($this->studio->otherProject, ApprovalStatus::Pending);
        $this->approval($this->studio->otherProject, ApprovalStatus::Pending);
        // Bu müştəridə: qərar verilmiş və geri çəkilmiş sorğular sayılmır.
        $this->approval($this->studio->project, ApprovalStatus::Approved);
        $this->approval($this->studio->project, ApprovalStatus::Draft);

        $html = $this->asClient()->get(route('portal.notifications'))->assertOk()->getContent();
        $this->assertSame('1', $this->navBadge($html, 'approvals'));

        $html = $this->actingAs($this->studio->secondPortalUser, 'customer')
            ->get(route('portal.notifications'))->assertOk()->getContent();
        $this->assertSame('2', $this->navBadge($html, 'approvals'));
    }

    public function test_another_clients_items_are_never_counted(): void
    {
        $other = $this->studio->otherProject;

        $this->publishMaterial($other, 'Yad material');
        $this->document($other, 'Yad müqavilə', true);
        DiaryEntry::create(['project_id' => $other->id, 'kind' => 'visit', 'body' => 'Yad səfər', 'published_at' => now()]);

        $nav = app(PortalBadges::class)->nav($this->studio->portalUser);
        $this->assertSame(0, $nav['projects']);
        $this->assertSame(0, $nav['documents']);
        // İcmaldakı 1 — dünyanın öz (bu müştəriyə aid) smeta sorğusudur.
        $this->assertSame(['overview' => 1, 'brief' => 0, 'stages' => 0, 'files' => 0, 'procurement' => 0, 'diary' => 0],
            app(PortalBadges::class)->project($this->studio->portalUser, $this->studio->project->id));

        // Yad müştərinin özü onları görür.
        $theirs = app(PortalBadges::class)->for($this->studio->secondPortalUser);
        $this->assertSame(1, $theirs['projects'][$other->id]['files']);
        $this->assertSame(1, $theirs['projects'][$other->id]['diary']);
        $this->assertSame(1, $theirs['nav']['documents']);
    }

    public function test_draft_and_archived_projects_and_unpublished_entries_are_not_counted(): void
    {
        $draft = $this->clientProject('draft');
        $archived = $this->clientProject('archived');

        foreach ([$draft, $archived] as $project) {
            $this->publishMaterial($project, 'Material');
            $this->document($project, 'Sənəd', true);
            $this->approval($project, ApprovalStatus::Pending);
        }

        // Dərc edilməmiş gündəlik qeydi.
        DiaryEntry::create(['project_id' => $this->studio->project->id, 'kind' => 'visit', 'body' => 'Qaralama']);

        $badges = app(PortalBadges::class)->for($this->studio->portalUser);

        $this->assertArrayNotHasKey($draft->id, $badges['projects']);
        $this->assertArrayNotHasKey($archived->id, $badges['projects']);
        $this->assertSame(0, $badges['nav']['documents']);
        $this->assertSame(1, $badges['nav']['approvals']);
        $this->assertSame(0, $badges['projects'][$this->studio->project->id]['diary']);
    }

    public function test_stage_status_change_and_diary_publication_are_new_until_their_section_is_opened(): void
    {
        $project = $this->studio->project;

        $this->studio->stage->update(['status' => 'review']);
        DiaryEntry::create(['project_id' => $project->id, 'kind' => 'visit', 'body' => 'Səfər', 'published_at' => now()]);

        $html = $this->asClient()->get(route('portal.projects.show', $project))->getContent();
        $this->assertSame('1', $this->tabBadge($html, 'stages'));
        $this->assertSame('1', $this->tabBadge($html, 'diary'));

        $this->asClient()->get(route('portal.stages', $project))->assertOk();
        $html = $this->asClient()->get(route('portal.diary', $project))->assertOk()->getContent();

        $this->assertNull($this->tabBadge($html, 'stages'));
        $this->assertNull($this->tabBadge($html, 'diary'));
    }

    /**
     * Deploy-dan əvvəl paylaşılanlar köhnə müştəriyə «yeni» sayılmır — nişanlar
     * `portal_badges_since` ayarından (köçürmə yazır) sayılır, hesab nə qədər
     * köhnə olsa da.
     */
    public function test_items_shared_before_badges_went_live_are_not_new_for_an_old_client(): void
    {
        $project = $this->studio->project;
        $this->studio->portalUser->forceFill(['created_at' => now()->subYear()])->saveQuietly();

        DiaryEntry::create(['project_id' => $project->id, 'kind' => 'visit', 'body' => 'Köhnə səfər', 'published_at' => now()->subMonth()]);
        Setting::set(PortalBadges::SINCE_SETTING, now()->subWeek()->format('Y-m-d H:i:s'));
        app()->forgetScopedInstances();

        $html = $this->asClient()->get(route('portal.projects.show', $project))->getContent();
        $this->assertNull($this->tabBadge($html, 'diary'), 'Deploy-dan əvvəl dərc olunan qeyd «yeni» sayılmamalıdır.');

        DiaryEntry::create(['project_id' => $project->id, 'kind' => 'visit', 'body' => 'Yeni səfər', 'published_at' => now()]);
        app()->forgetScopedInstances();

        $html = $this->asClient()->get(route('portal.projects.show', $project))->getContent();
        $this->assertSame('1', $this->tabBadge($html, 'diary'));
    }

    public function test_a_presented_brief_waits_for_the_client_in_brief_and_overview(): void
    {
        $owner = $this->studio->user('owner');
        $template = app(BriefBuilderService::class)->createTemplate('Fərdi brif', null, $owner);

        $html = $this->asClient()->get(route('portal.projects.show', $this->studio->project))->getContent();
        $this->assertNull($this->tabBadge($html, 'brief'));
        $this->assertSame('1', $this->tabBadge($html, 'overview'));

        app(BriefService::class)->present($this->studio->project, $template, $owner);

        $html = $this->asClient()->get(route('portal.projects.show', $this->studio->project))->getContent();
        $this->assertSame('1', $this->tabBadge($html, 'brief'));
        // «Sizdən gözlənilən»: smeta sorğusu + brif.
        $this->assertSame('2', $this->tabBadge($html, 'overview'));
        $this->assertStringContainsString('2. Brif (1)</option>', $html);
    }

    public function test_more_than_nine_items_are_capped_and_shown_in_the_mobile_menu(): void
    {
        foreach (range(1, 12) as $i) {
            DiaryEntry::create(['project_id' => $this->studio->project->id, 'kind' => 'report', 'body' => 'Hesabat '.$i, 'published_at' => now()]);
        }

        $html = $this->asClient()->get(route('portal.projects.show', $this->studio->project))->getContent();

        $this->assertSame('9+', $this->tabBadge($html, 'diary'));
        $this->assertStringContainsString('6. Müəllif nəzarəti (9+)</option>', $html);
        $this->assertSame('9+', PortalBadges::label(10));
        $this->assertSame('9', PortalBadges::label(9));
        $this->assertNull(PortalBadges::label(0));
    }

    public function test_unread_notifications_are_counted_and_cleared_by_mark_all_read(): void
    {
        foreach ([null, null, now()->toDateTimeString()] as $readAt) {
            $this->studio->portalUser->notifications()->create([
                'id' => (string) Str::uuid(), 'type' => AutomationAlert::class,
                'data' => ['title' => 'Bildiriş'], 'read_at' => $readAt,
            ]);
        }

        $html = $this->asClient()->get(route('portal.profile'))->assertOk()->getContent();
        $this->assertSame('2', $this->navBadge($html, 'notifications'));

        $this->asClient()->post(route('portal.notifications.read-all'))->assertRedirect();

        $html = $this->asClient()->get(route('portal.profile'))->getContent();
        $this->assertNull($this->navBadge($html, 'notifications'));
    }

    public function test_the_number_of_queries_does_not_grow_with_projects(): void
    {
        $count = function (): int {
            $user = ClientUser::query()->findOrFail($this->studio->portalUser->id);
            app()->forgetScopedInstances();

            DB::flushQueryLog();
            DB::enableQueryLog();
            app(PortalBadges::class)->for($user);
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        $this->publishMaterial($this->studio->project, 'Bir');
        // Ayarlar keşi (Setting, 1 saat) ilk sorğuda bir dəfə dolur — ölçmədən əvvəl isinsin.
        Setting::getRaw(PortalBadges::SINCE_SETTING);
        $one = $count();

        foreach (range(1, 4) as $i) {
            $project = $this->clientProject('active');
            $this->publishMaterial($project, 'Material '.$i);
            DiaryEntry::create(['project_id' => $project->id, 'kind' => 'visit', 'body' => 'Səfər', 'published_at' => now()]);
        }

        $this->assertSame($one, $count());
        $this->assertLessThanOrEqual(12, $one);
        $this->assertSame(5, app(PortalBadges::class)->nav($this->studio->portalUser)['projects']);

        // «Layihələrim» siyahısı: hər kartda həmin layihənin yenilikləri.
        $html = $this->asClient()->get(route('portal.home'))->assertOk()->getContent();
        $this->assertSame('5', $this->navBadge($html, 'projects'));
        $this->assertSame('1', preg_match('/data-portal-badge="([^"]+)"[^>]*data-project-badge="'.$this->studio->project->id.'"/', $html, $m) ? $m[1] : null);
    }

    // ── Köməkçilər ───────────────────────────────────────────────────────────

    private function asClient(): static
    {
        return $this->actingAs($this->studio->portalUser, 'customer');
    }

    private function navBadge(string $html, string $key): ?string
    {
        return preg_match('/data-portal-badge="([^"]+)"[^>]*data-nav-badge="'.$key.'"/', $html, $m) ? $m[1] : null;
    }

    private function tabBadge(string $html, string $key): ?string
    {
        return preg_match('/data-portal-badge="([^"]+)"[^>]*data-tab-badge="'.$key.'"/', $html, $m) ? $m[1] : null;
    }

    private function publishMaterial(Project $project, string $title): void
    {
        $path = 'materials/'.Str::slug($title).'-'.Str::random(4).'.pdf';
        Storage::disk('public')->put($path, '%PDF-1.4');

        app(MaterialService::class)->create($project, [
            'title' => $title, 'type' => 'layout',
            'files' => [$path],
            'visibility' => MaterialService::VISIBILITY_PUBLISHED,
        ], $this->studio->user('designer'));
    }

    private function procurementFile(string $title): ProcurementFile
    {
        $path = ProcurementFileService::DIRECTORY.'/'.Str::slug($title).'.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 komplekt');

        return app(ProcurementFileService::class)->create($this->studio->project, [
            'title' => $title, 'files' => [$path],
        ], $this->studio->user('procurement'));
    }

    private function document(Project $project, string $title, bool $visible): Document
    {
        return Document::create([
            'project_id' => $project->id,
            'type' => DocumentType::Other->value,
            'title' => $title,
            'file_path' => 'docs/'.Str::slug($title).'.pdf',
            'visible_to_client' => $visible,
        ]);
    }

    private function approval(Project $project, ApprovalStatus $status): Approval
    {
        return Approval::create([
            'approvable_type' => 'budget_line',
            'approvable_id' => $this->studio->budgetLine->id,
            'project_id' => $project->id,
            'requested_by_user_id' => $this->studio->user('project_manager')->id,
            'status' => $status->value,
        ]);
    }

    private function clientProject(string $status): Project
    {
        return Project::create([
            'client_id' => $this->studio->client->id,
            'name' => 'Əlavə layihə '.Str::random(4),
            'type' => 'apartment',
            'status' => $status,
            'manager_user_id' => $this->studio->user('project_manager')->id,
        ]);
    }
}
