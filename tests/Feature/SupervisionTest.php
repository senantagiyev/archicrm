<?php

namespace Tests\Feature;

use App\Enums\AccessLevel;
use App\Enums\DiaryEntryKind;
use App\Enums\Domain;
use App\Enums\PunchIssueStatus;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Pages\EditProject;
use App\Filament\Resources\ProjectResource\RelationManagers\PunchListRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\SupervisionRelationManager;
use App\Models\DiaryEntry;
use App\Models\PunchListIssue;
use App\Models\Role;
use App\Models\Supervision\SupervisionEntry;
use App\Models\User;
use App\Notifications\PunchIssueAssigned;
use App\Services\Supervision\PunchIssueTimeline;
use App\Support\AccessMatrix;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportRedirects\SupportRedirects;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * Müəllif nəzarəti: «Səfərlər və hesabatlar» + «İradlar» (TZ §8, qəbul
 * meyarı 10, ssenari 3).
 *
 * Ssenari: əməkdaş telefondan irad yaradır (foto, məsul, müddət) → məsul
 * şəxs onu «Mənə təyin olunanlar»da görür, nəticəni foto + qeydlə yazır →
 * yoxlayan bağlayır; bağlanma və dəyişiklik tarixçəsi saxlanılır, fotolar
 * yenidən yüklənmədən başqa yerdə (səfərdən irada) işlənir.
 */
class SupervisionTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $studio;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->studio = StudioWorld::make('supervision');
    }

    protected function tearDown(): void
    {
        AccessMatrix::flushCache();

        parent::tearDown();
    }

    public function test_an_issue_is_created_from_the_short_form_with_photo_responsible_and_due_date(): void
    {
        Notification::fake();
        $manager = $this->asStaff('project_manager');
        $designer = $this->studio->user('designer');

        $this->issues()
            ->assertSee('Əlavə et')
            ->callTableAction('create', data: [
                'type' => SupervisionEntry::TYPE_ISSUE,
                'issue' => [
                    'title' => 'Mətbəxdə kafel çatlayıb',
                    'photos' => [UploadedFile::fake()->image('kafel.jpg', 40, 40)],
                    'responsible_user_id' => $designer->id,
                    'due_date' => now()->addDays(3)->toDateString(),
                    'priority' => 'normal',
                ],
            ])
            ->assertHasNoTableActionErrors();

        $issue = $this->inStudio(fn () => PunchListIssue::sole());

        $this->assertSame('Mətbəxdə kafel çatlayıb', $issue->title);
        $this->assertSame($designer->id, $issue->responsible_user_id);
        $this->assertSame(now()->addDays(3)->toDateString(), $issue->due_date->toDateString());
        $this->assertSame(PunchIssueStatus::Assigned, $issue->status, 'Məsul şəxslə açılan irad dərhal təyin olunmuş sayılır.');
        $this->assertSame($manager->id, $issue->created_by_user_id);
        $this->assertCount(1, $issue->photoPaths());
        Storage::disk('public')->assertExists($issue->photoPaths()[0]);

        Notification::assertSentTo($designer, PunchIssueAssigned::class);
    }

    public function test_the_responsible_person_sees_the_issue_records_the_result_and_the_history_is_kept(): void
    {
        $designer = $this->studio->user('designer');
        $issue = $this->issue('Qapı tənzimlənməyib', $designer);
        $someoneElse = $this->issue('Təchizatın iradı', $this->studio->user('procurement'));

        $this->asStaff('designer');

        $this->issues()
            ->filterTable('assigned_to_me')
            ->assertCanSeeTableRecords([$issue])
            ->assertCanNotSeeTableRecords([$someoneElse])
            ->assertTableActionVisible('recordResolution', $issue)
            ->assertTableActionHidden('closeIssue', $issue)
            ->callTableAction('recordResolution', $issue, data: [
                'resolution_note' => 'Menteşələr tənzimləndi, qapı sərbəst bağlanır.',
                'resolved_photos' => [UploadedFile::fake()->image('qapi.jpg', 40, 40)],
            ])
            ->assertHasNoTableActionErrors();

        $issue->refresh();
        $this->assertSame(PunchIssueStatus::Resolved, $issue->status);
        $this->assertSame('Menteşələr tənzimləndi, qapı sərbəst bağlanır.', $issue->resolution_note);
        $this->assertSame($designer->id, $issue->resolved_by_user_id);
        $this->assertNotNull($issue->resolved_at);
        $this->assertCount(1, $issue->resolvedPhotoPaths());
        Storage::disk('public')->assertExists($issue->resolvedPhotoPaths()[0]);

        // Yoxlayan bağlayır.
        $manager = $this->asStaff('project_manager');

        $this->issues()
            ->assertTableActionHidden('recordResolution', $issue)
            ->callTableAction('closeIssue', $issue, data: ['comment' => 'Yoxladım, qəbul edildi.'])
            ->assertHasNoTableActionErrors();

        $issue->refresh();
        $this->assertSame(PunchIssueStatus::Closed, $issue->status);
        $this->assertSame($manager->id, $issue->closed_by_user_id);
        $this->assertNotNull($issue->closed_at);

        // Tarixçə: yaradılış → nəticə → bağlanma + şərh, kim və nə vaxt.
        $timeline = $this->inStudio(fn () => app(PunchIssueTimeline::class)->for($issue->fresh()));
        $titles = $timeline->pluck('title')->all();

        $this->assertContains('İrad qeydə alındı', $titles);
        $this->assertContains('Düzəlişin nəticəsi qeyd edildi', $titles);
        $this->assertContains('İrad bağlandı', $titles);
        $this->assertContains('Şərh', $titles);
        $this->assertSame($designer->name, $timeline->firstWhere('title', 'Düzəlişin nəticəsi qeyd edildi')['actor']);
        $this->assertSame($manager->name, $timeline->firstWhere('title', 'İrad bağlandı')['actor']);

        // Panel: müzakirə pəncərəsində tarixçə və fotolar görünür, şərh yazılır.
        $this->issues()
            ->mountTableAction('history', $issue)
            ->assertMountedActionModalSee([
                'Menteşələr tənzimləndi, qapı sərbəst bağlanır.',
                'İrad bağlandı',
                'Yoxladım, qəbul edildi.',
                'Düzəlişdən sonra (1)',
                'Endir',
            ])
            ->setTableActionData(['comment' => 'Müştəri də baxdı, razıdır.'])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertTrue($issue->comments()->where('body', 'Müştəri də baxdı, razıdır.')->exists());
    }

    public function test_returning_for_rework_requires_a_reason_and_reopens_the_issue(): void
    {
        $designer = $this->studio->user('designer');
        $issue = $this->issue('Plintus qopub', $designer);
        $this->inStudio(fn () => $issue->recordResolution($designer, 'Yapışdırıldı.'));

        $this->asStaff('project_manager');

        $this->issues()
            ->callTableAction('returnForRework', $issue, data: ['reason' => ''])
            ->assertHasTableActionErrors(['reason' => 'required']);

        $this->assertSame(PunchIssueStatus::Resolved, $issue->fresh()->status);

        $this->issues()
            ->callTableAction('returnForRework', $issue, data: ['reason' => 'Künc hələ də aralıdır.'])
            ->assertHasNoTableActionErrors();

        $issue->refresh();
        $this->assertSame(PunchIssueStatus::Rejected, $issue->status);
        $this->assertTrue($issue->comments()->where('body', 'like', '%Künc hələ də aralıdır.%')->exists());

        // Yenidən işə qaytarılmış irad məsul şəxsin siyahısındadır.
        $this->asStaff('designer');
        $this->issues()
            ->filterTable('assigned_to_me')
            ->assertCanSeeTableRecords([$issue])
            ->assertTableActionVisible('recordResolution', $issue);
    }

    public function test_an_issue_raised_on_a_site_visit_reuses_its_photos_without_reupload(): void
    {
        $this->asStaff('project_manager');
        $designer = $this->studio->user('designer');

        $this->visits()
            ->callTableAction('create', data: [
                'type' => DiaryEntryKind::Visit->value,
                'diary' => [
                    'visited_on' => today()->toDateString(),
                    'body' => 'Obyektə səfər: mətbəx və dəhliz yoxlanıldı.',
                    'status' => 'new',
                    'photos' => [
                        UploadedFile::fake()->image('metbex.jpg', 40, 40),
                        UploadedFile::fake()->image('dehliz.jpg', 40, 40),
                    ],
                ],
            ])
            ->assertHasNoTableActionErrors();

        $visit = $this->inStudio(fn () => DiaryEntry::sole());
        $this->assertSame(DiaryEntryKind::Visit, $visit->kind);
        $this->assertSame(today()->toDateString(), $visit->visited_on->toDateString());
        [$kitchen, $hall] = $visit->photoPaths();
        $filesBefore = count(Storage::disk('public')->allFiles());

        $this->visits()
            ->callTableAction('createIssue', $visit, data: [
                'title' => 'Dəhlizdə plintus qopub',
                'photos' => [$hall],
                'responsible_user_id' => $designer->id,
                'due_date' => now()->addWeek()->toDateString(),
            ])
            ->assertHasNoTableActionErrors();

        $issue = $this->inStudio(fn () => PunchListIssue::sole());
        $this->assertSame($visit->id, $issue->diary_entry_id);
        $this->assertSame([$hall], $issue->photoPaths(), 'Foto yolu irada keçmədi.');
        $this->assertSame(PunchIssueStatus::Assigned, $issue->status);
        $this->assertSame($filesBefore, count(Storage::disk('public')->allFiles()), 'Foto yenidən yükləndi / kopyalandı.');

        $this->assertNotContains($kitchen, $issue->photoPaths());

        // Başqa qeydin (yad) faylı brauzerdən göndərilsə də irada düşmür.
        $this->visits()->callTableAction('createIssue', $visit, data: [
            'title' => 'Yad foto',
            'photos' => ['punchlist/yad.jpg'],
        ]);

        $leaked = $this->inStudio(fn () => PunchListIssue::where('title', 'Yad foto')->get())
            ->contains(fn (PunchListIssue $other) => in_array('punchlist/yad.jpg', $other->photoPaths(), true));
        $this->assertFalse($leaked, 'Yad fayl yolu irada yazıldı.');
    }

    public function test_legacy_single_photo_columns_stay_readable(): void
    {
        $issue = $this->inStudio(fn () => PunchListIssue::create([
            'project_id' => $this->studio->project->id,
            'title' => 'Köhnə qüsur',
            'photo_url' => 'punchlist/kohne.jpg',
            'resolved_photo_url' => 'punchlist/kohne-hell.jpg',
        ]));

        $this->assertSame(['punchlist/kohne.jpg'], $issue->photoPaths());
        $this->assertSame(['punchlist/kohne-hell.jpg'], $issue->resolvedPhotoPaths());
    }

    // ═══════════════ Vahid siyahı (sahibkar, 2026-10-22, bənd 8) ═══════════════

    public function test_the_supervision_tab_is_one_manager_and_old_links_still_land_on_it(): void
    {
        $this->assertSame(SupervisionRelationManager::class, ProjectResource::getRelations()['supervision']);
        $this->assertStringContainsString('relation=supervision', PunchListRelationManager::urlFor($this->studio->project));
        $this->assertSame(
            SupervisionRelationManager::urlFor($this->studio->project),
            PunchListRelationManager::urlFor($this->studio->project),
        );
    }

    public function test_visits_reports_and_issues_share_one_timeline_with_a_type_filter(): void
    {
        $visit = $this->diary(DiaryEntryKind::Visit, 'Səfər qeydi', '2026-10-01');
        $report = $this->diary(DiaryEntryKind::Report, 'Hesabat qeydi', '2026-10-05');
        $issue = $this->issue('Kafel çatlayıb', $this->studio->user('designer'));

        $this->asStaff('project_manager');

        $this->supervision()
            ->assertCanSeeTableRecords([$visit, $report, $issue])
            ->assertSee(['Səfər', 'Hesabat', 'İrad'])
            ->filterTable('type', SupervisionEntry::TYPE_ISSUE)
            ->assertCanSeeTableRecords([$issue])
            ->assertCanNotSeeTableRecords([$visit, $report])
            ->filterTable('type', SupervisionEntry::TYPE_VISIT)
            ->assertCanSeeTableRecords([$visit])
            ->assertCanNotSeeTableRecords([$report, $issue])
            ->filterTable('type', SupervisionEntry::TYPE_REPORT)
            ->assertCanSeeTableRecords([$report])
            ->assertCanNotSeeTableRecords([$visit, $issue]);

        // Sətir əməliyyatları növə görədir.
        $this->supervision()
            ->assertTableActionVisible('createIssue', $visit)
            ->assertTableActionHidden('createIssue', $issue)
            ->assertTableActionVisible('recordResolution', $issue)
            ->assertTableActionHidden('recordResolution', $visit)
            ->assertTableActionVisible('publish', $report)
            ->assertTableActionHidden('publish', $issue)
            ->assertTableActionVisible('changesAndDecisions', $issue)
            ->assertTableActionHidden('changesAndDecisions', $visit);
    }

    public function test_diary_entries_are_published_edited_and_deleted_from_the_unified_list(): void
    {
        $report = $this->diary(DiaryEntryKind::Report, 'Aylıq hesabat', '2026-10-05');
        $this->asStaff('project_manager');

        $this->supervision()
            ->callTableAction('publish', $report)
            ->assertHasNoTableActionErrors();
        $this->assertNotNull($report->fresh()->published_at);

        $this->supervision()
            ->callTableAction('changeStatus', $report, data: ['status' => 'done'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('done', $report->fresh()->status->value);

        $this->supervision()
            ->mountTableAction('edit', $report)
            ->assertTableActionDataSet(['body' => 'Aylıq hesabat', 'kind' => DiaryEntryKind::Report->value])
            ->setTableActionData(['body' => 'Aylıq hesabat (yenilənib)', 'kind' => DiaryEntryKind::Visit->value])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();
        $this->assertSame('Aylıq hesabat (yenilənib)', $report->fresh()->body);
        $this->assertSame(DiaryEntryKind::Visit, $report->fresh()->kind);

        $this->supervision()
            ->callTableAction('unpublish', $report)
            ->assertHasNoTableActionErrors();
        $this->assertNull($report->fresh()->published_at);

        $this->supervision()->callTableAction('delete', $report);
        $this->assertNull($this->inStudio(fn () => DiaryEntry::find($report->id)));
    }

    public function test_issues_are_edited_and_deleted_from_the_unified_list(): void
    {
        $issue = $this->issue('Qapı', $this->studio->user('designer'));
        $this->asStaff('project_manager');

        $this->supervision()
            ->mountTableAction('edit', $issue)
            ->assertTableActionDataSet(['title' => 'Qapı'])
            ->setTableActionData(['title' => 'Qapı tənzimlənməyib', 'room' => 'Dəhliz'])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();
        $this->assertSame('Qapı tənzimlənməyib', $issue->fresh()->title);
        $this->assertSame('Dəhliz', $issue->fresh()->room);

        $this->supervision()->callTableAction('delete', $issue);
        $this->assertNull($this->inStudio(fn () => PunchListIssue::find($issue->id)));
    }

    /** Görə bilmədiyi növün sətirləri vahid siyahıya da düşmür. */
    public function test_a_role_without_the_diary_domain_sees_only_issues(): void
    {
        $visit = $this->diary(DiaryEntryKind::Visit, 'Gizli səfər', '2026-10-01');
        $issue = $this->issue('Görünən irad', $this->studio->user('designer'));

        $role = $this->inStudio(fn () => Role::create([
            'key' => 'yalniz_iradlar',
            'name' => 'Yalnız iradlar',
            'levels' => [
                Domain::Projects->value => AccessLevel::View->value,
                Domain::StagesTasks->value => AccessLevel::Edit->value,
                Domain::FilesDocuments->value => AccessLevel::None->value,
            ],
            'own_projects_only' => false,
            'is_system' => false,
            'active' => true,
        ]));
        $this->studio->user('visualizer')->forceFill(['role_id' => $role->id])->save();

        $this->asStaff('visualizer');

        $this->supervision()
            ->assertCanSeeTableRecords([$issue])
            ->assertCanNotSeeTableRecords([$visit]);
    }

    // ═══════════════════════ Köməkçilər ═══════════════════════

    private function diary(DiaryEntryKind $kind, string $body, string $date): DiaryEntry
    {
        return $this->inStudio(fn () => DiaryEntry::create([
            'project_id' => $this->studio->project->id,
            'author_user_id' => $this->studio->user('project_manager')->id,
            'kind' => $kind->value,
            'visited_on' => $date,
            'body' => $body,
        ]));
    }

    private function supervision(): Testable
    {
        return $this->issues();
    }

    private function issue(string $title, ?User $responsible): PunchListIssue
    {
        return $this->inStudio(fn () => PunchListIssue::create([
            'project_id' => $this->studio->project->id,
            'title' => $title,
            'responsible_user_id' => $responsible?->id,
            'status' => PunchIssueStatus::Assigned->value,
            'due_date' => now()->addDays(2)->toDateString(),
        ]));
    }

    private function issues(): Testable
    {
        return Livewire::test(SupervisionRelationManager::class, [
            'ownerRecord' => $this->studio->project,
            'pageClass' => EditProject::class,
        ]);
    }

    private function visits(): Testable
    {
        return Livewire::test(SupervisionRelationManager::class, [
            'ownerRecord' => $this->studio->project,
            'pageClass' => EditProject::class,
        ]);
    }

    private function asStaff(string $role): User
    {
        $user = $this->studio->user($role);

        $this->flushSession();
        while (SupportRedirects::$redirectorCacheStack !== []) {
            app()->instance('redirect', array_pop(SupportRedirects::$redirectorCacheStack));
        }

        AccessMatrix::flushCache();
        $this->actingAs($user);
        Filament::setCurrentPanel('app');

        return $user;
    }

    private function inStudio(callable $callback): mixed
    {
        return value($callback);
    }
}
