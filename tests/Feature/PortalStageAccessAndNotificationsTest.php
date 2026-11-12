<?php

namespace Tests\Feature;

use App\Models\StageTemplate;
use App\Models\Task;
use App\Notifications\PortalProjectUpdate;
use App\Services\Design\MaterialService;
use App\Services\Stages\StageTemplateService;
use Database\Seeders\TranslationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * Müştəri testi (2026-11-11), iki problem:
 *  1. Mərhələ portalda AÇILMIRDI — fayllara baxmaq / yükləmək olmurdu.
 *  2. Yeni mərhələ / tapşırıq açılanda müştəriyə bildiriş GETMİRDİ; bildirişə
 *     klik müvafiq mərhələni / tapşırığı açmalıdır.
 */
class PortalStageAccessAndNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $studio;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seed(TranslationSeeder::class);
        $this->studio = StudioWorld::make('merhele');
    }

    // ───────────────────────────── Bildirişlər ─────────────────────────────

    public function test_a_new_stage_notifies_the_client_with_a_link_to_the_stage(): void
    {
        Notification::fake();

        $stage = $this->studio->project->stages()->create(['name' => 'Mebelləşdirmə', 'position' => 2, 'status' => 'not_started']);

        Notification::assertSentTo($this->studio->portalUser, PortalProjectUpdate::class, function (PortalProjectUpdate $n, array $channels) use ($stage) {
            $data = $n->toDatabase($this->studio->portalUser);

            return $n->kind === PortalProjectUpdate::KIND_STAGE
                && in_array('database', $channels, true)
                && in_array('mail', $channels, true)
                && $data['stage_id'] === $stage->id
                && $data['url'] === route('portal.stages.show', [$this->studio->project, $stage])
                && str_contains($data['title'], 'Mebelləşdirmə');
        });

        // Başqa müştəri yad layihənin mərhələsindən xəbər tutmur.
        Notification::assertNotSentTo($this->studio->secondPortalUser, PortalProjectUpdate::class);
    }

    public function test_a_new_task_notifies_the_client_and_links_to_the_task_on_its_stage(): void
    {
        Notification::fake();

        $task = Task::create([
            'project_id' => $this->studio->project->id,
            'stage_id' => $this->studio->stage->id,
            'title' => '3 variant hazırla',
            'status' => 'todo',
        ]);

        Notification::assertSentTo($this->studio->portalUser, PortalProjectUpdate::class, function (PortalProjectUpdate $n) use ($task) {
            $data = $n->toDatabase($this->studio->portalUser);

            return $n->kind === PortalProjectUpdate::KIND_TASK
                && $data['task_id'] === $task->id
                && $data['stage_id'] === $this->studio->stage->id
                && $data['url'] === route('portal.stages.show', [$this->studio->project, $this->studio->stage]).'#task-'.$task->id;
        });
    }

    public function test_the_notification_text_follows_the_clients_language(): void
    {
        Notification::fake();
        $this->studio->portalUser->update(['locale' => 'ru']);

        $this->studio->project->stages()->create(['name' => 'Обмерный план', 'position' => 2, 'status' => 'not_started']);

        Notification::assertSentTo($this->studio->portalUser, PortalProjectUpdate::class, function (PortalProjectUpdate $n) {
            $data = $n->toDatabase($this->studio->portalUser->fresh());

            return str_starts_with($data['title'], 'Новый этап')
                && str_contains($data['body'], 'Проект');
        });
    }

    public function test_draft_projects_send_nothing_to_the_client(): void
    {
        Notification::fake();
        $this->studio->project->update(['status' => 'draft']);

        $stage = $this->studio->project->stages()->create(['name' => 'Gizli', 'position' => 2, 'status' => 'not_started']);
        Task::create(['project_id' => $this->studio->project->id, 'stage_id' => $stage->id, 'title' => 'Daxili', 'status' => 'todo']);

        Notification::assertNotSentTo($this->studio->portalUser, PortalProjectUpdate::class);
    }

    public function test_a_template_sends_one_summary_instead_of_one_mail_per_stage(): void
    {
        Notification::fake();

        $template = StageTemplate::create(['name' => ['az' => 'Mənzil'], 'key' => 'flat-test', 'position' => 1, 'active' => true]);
        foreach (['Ölçü', 'Konsept', 'İşçi layihə'] as $i => $name) {
            $template->items()->create(['name' => ['az' => $name], 'position' => $i + 1, 'default_duration_days' => 5]);
        }

        app(StageTemplateService::class)->apply($this->studio->project, $template);

        Notification::assertSentToTimes($this->studio->portalUser, PortalProjectUpdate::class, 1);
        Notification::assertSentTo($this->studio->portalUser, PortalProjectUpdate::class, fn (PortalProjectUpdate $n) => $n->kind === PortalProjectUpdate::KIND_STAGES && $n->count === 3);
    }

    public function test_a_failing_mail_does_not_block_creating_the_stage(): void
    {
        config(['mail.default' => 'failover', 'mail.mailers.failover' => ['transport' => 'failover', 'mailers' => []]]);

        $stage = $this->studio->project->stages()->create(['name' => 'Poçtsuz', 'position' => 2, 'status' => 'not_started']);

        $this->assertModelExists($stage);
    }

    // ───────────────────────────── Mərhələ səhifəsi ─────────────────────────────

    public function test_the_stage_list_links_each_stage_to_its_page(): void
    {
        $this->actingAs($this->studio->portalUser, 'customer')
            ->get(route('portal.stages', $this->studio->project))
            ->assertOk()
            ->assertSee(route('portal.stages.show', [$this->studio->project, $this->studio->stage]), false)
            ->assertSee('Tapşırıqlar — 1');
    }

    public function test_the_stage_page_shows_tasks_and_published_files_with_view_and_download(): void
    {
        Storage::disk('public')->put('materials/plan.pdf', '%PDF-1.4 test');
        Storage::disk('public')->put('materials/plan.dwg', 'DWG');
        $materials = app(MaterialService::class);
        $designer = $this->studio->user('designer');

        $published = $materials->create($this->studio->project, [
            'title' => 'Plan həlli', 'type' => 'layout', 'stage_id' => $this->studio->stage->id,
            'files' => ['materials/plan.pdf', 'materials/plan.dwg'],
            'file_names' => ['materials/plan.pdf' => 'plan.pdf', 'materials/plan.dwg' => 'plan.dwg'],
            'visibility' => MaterialService::VISIBILITY_PUBLISHED,
        ], $designer);
        $materials->create($this->studio->project, [
            'title' => 'Daxili qaralama', 'type' => 'layout', 'stage_id' => $this->studio->stage->id,
            'files' => ['materials/plan.pdf'], 'visibility' => MaterialService::VISIBILITY_INTERNAL,
        ], $designer);
        $this->studio->task->update(['description' => 'Müştəri çətin adamdır — daxili qeyd']);

        $version = $published->publishedVersion;
        $viewUrl = route('portal.materials.download', [$this->studio->project, $published->id, $version->id, 0, 'view' => 1]);
        $downloadUrl = route('portal.materials.download', [$this->studio->project, $published->id, $version->id, 1]);

        $this->actingAs($this->studio->portalUser, 'customer')
            ->get(route('portal.stages.show', [$this->studio->project, $this->studio->stage]))
            ->assertOk()
            ->assertSee('Eskiz')
            ->assertSee('Planlaşdırma')
            ->assertSee('id="task-'.$this->studio->task->id.'"', false)
            ->assertSee('Plan həlli')
            ->assertSee($viewUrl, false)
            ->assertSee($downloadUrl, false)
            ->assertDontSee('Daxili qaralama')
            ->assertDontSee('daxili qeyd');

        // PDF brauzerdə açılır, DWG həmişə yüklənir.
        $this->actingAs($this->studio->portalUser, 'customer')->get($viewUrl)
            ->assertOk()
            ->assertHeader('content-disposition', 'inline; filename=plan.pdf');

        $dwg = $this->actingAs($this->studio->portalUser, 'customer')
            ->get(route('portal.materials.download', [$this->studio->project, $published->id, $version->id, 1, 'view' => 1]));
        $dwg->assertOk();
        $this->assertStringStartsWith('attachment', $dwg->headers->get('content-disposition'));
    }

    public function test_opening_the_stage_marks_its_notifications_read(): void
    {
        $stage = $this->studio->project->stages()->create(['name' => 'Yeni', 'position' => 2, 'status' => 'not_started']);
        Task::create(['project_id' => $this->studio->project->id, 'stage_id' => $stage->id, 'title' => 'İş', 'status' => 'todo']);

        $user = $this->studio->portalUser;
        $this->assertSame(2, $user->unreadNotifications()->where('data->stage_id', $stage->id)->count());

        $this->actingAs($user, 'customer')
            ->get(route('portal.stages.show', [$this->studio->project, $stage]))
            ->assertOk();

        $this->assertSame(0, $user->unreadNotifications()->where('data->stage_id', $stage->id)->count());
        // Digər mərhələnin bildirişi oxunmamış qalır.
        $this->assertGreaterThan(0, $user->unreadNotifications()->where('data->stage_id', $this->studio->stage->id)->count());
    }

    public function test_the_notification_link_opens_from_the_feed(): void
    {
        $stage = $this->studio->project->stages()->create(['name' => 'Klik', 'position' => 2, 'status' => 'not_started']);

        $this->actingAs($this->studio->portalUser, 'customer')
            ->get(route('portal.notifications'))
            ->assertOk()
            ->assertSee(route('portal.stages.show', [$this->studio->project, $stage]), false)
            ->assertSee('Yeni mərhələ: «Klik»');
    }

    public function test_a_foreign_or_unknown_stage_is_404(): void
    {
        $foreign = $this->studio->otherProject->stages()->create(['name' => 'Yad', 'position' => 1, 'status' => 'not_started']);

        // Öz layihəsinin URL-i ilə yad mərhələ.
        $this->actingAs($this->studio->portalUser, 'customer')
            ->get(route('portal.stages.show', [$this->studio->project, $foreign]))
            ->assertNotFound();

        // Yad layihə.
        $this->actingAs($this->studio->portalUser, 'customer')
            ->get(route('portal.stages.show', [$this->studio->otherProject, $foreign]))
            ->assertNotFound();
    }

    public function test_guests_cannot_open_a_stage(): void
    {
        $this->get(route('portal.stages.show', [$this->studio->project, $this->studio->stage]))
            ->assertRedirect();
    }
}
