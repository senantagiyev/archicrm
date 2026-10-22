<?php

namespace Tests\Feature;

use App\Enums\DeliverableType;
use App\Enums\TaskStatus;
use App\Filament\Pages\Calendar;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\ApprovalResource;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\TaskResource;
use App\Models\Brief;
use App\Models\Deliverable;
use App\Models\Expense;
use App\Models\Meeting;
use App\Models\Project;
use App\Models\PunchListIssue;
use App\Models\Task;
use App\Models\User;
use App\Services\Finance\FinanceSummary;
use App\Support\AccessMatrix;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * «İcmal» dashboard-unun QA dəsti (2026-10-22): dizayna uyğunluq, rollar üzrə
 * məlumat, keçidlər və kənar hallar. Bütün testlər `preventLazyLoading` ilə
 * işləyir — lokal mühitdə (APP_ENV=local) tənbəl yükləmə səhifəni çökdürür.
 */
class DashboardQaTest extends TestCase
{
    use RefreshDatabase;

    private const ROLES = ['owner', 'project_manager', 'designer', 'visualizer', 'accountant', 'procurement'];

    private StudioWorld $studio;

    protected function setUp(): void
    {
        parent::setUp();

        AccessMatrix::flushCache();
        $this->studio = StudioWorld::make('alfa');
        $this->travelTo(today()->setTime(9, 0));
        Model::preventLazyLoading(true);
    }

    protected function tearDown(): void
    {
        Model::preventLazyLoading(false);

        parent::tearDown();
    }

    public function test_layout_follows_the_design_order(): void
    {
        $this->richData();
        $this->travelTo(today()->setDate(2026, 10, 17)->setTime(9, 0));

        $this->visit('owner')->assertOk()->assertSeeInOrder([
            '17 oktyabr 2026',
            'Salam, Alfa!',
            'Bu gün büroda nə baş verir?',
            'data-action="create-project"',
            'Layihə',
            'data-action="create-task"',
            'Tapşırıq',
            'Diqqət tələb edir',
            'data-attention-count',
            'Aktiv layihələr',
            'Hamısına bax',
            'Layihə', 'Mərhələ', 'Məsul', 'Son tarix',
            'Bu gün',
            'Tapşırıqlar',
            'Görüşlər',
            'Növbəti görüş',
            'Maliyyə',
            'Bu ay',
            'Daxil olan ödənişlər',
            'Gözlənilən ödənişlər',
            'Gecikmiş ödənişlər',
            'Xərclər',
        ], false);
    }

    /**
     * Hər rol üçün dashboard-dakı HƏR keçid açılmalıdır. Əvvəl mühasib (Layihələr
     * = Baxış) layihə sətrinə və «Rəyə bax» düyməsinə klikləyəndə 403 alırdı:
     * ProjectResource-da baxış səhifəsi yoxdur, «edit» Redaktə hüququ istəyir.
     */
    public function test_every_dashboard_link_opens_for_every_role(): void
    {
        $this->richData();

        foreach (self::ROLES as $role) {
            $html = (string) $this->visit($role)->assertOk()->getContent();
            $body = substr($html, (int) strpos($html, 'archi-dashboard'));

            preg_match_all('/href="([^"]+)"/', $body, $matches);

            foreach (array_unique($matches[1]) as $href) {
                $href = html_entity_decode($href);

                // Fayl endirmə marşrutları disk tələb edir — ayrıca testləri var.
                if (! str_starts_with($href, 'http') || str_contains($href, '/files/') || str_contains($href, '/materials/')) {
                    continue;
                }

                $this->assertSame(200, $this->as($role)->get($href)->status(), "$role: $href");
            }

            foreach (['/meetings', 'task-planner', 'profitability', 'purchase-orders', 'time-entries'] as $removed) {
                $this->assertStringNotContainsStringQuietly($removed, $body, "$role: silinmiş modula keçid ($removed)");
            }
        }
    }

    public function test_accountant_sees_project_rows_without_a_forbidden_link(): void
    {
        $this->asStaff('accountant');
        $dashboard = Livewire::test(Dashboard::class);
        $editUrl = ProjectResource::getUrl('edit', ['record' => $this->studio->project]);

        $dashboard->assertSee('data-project-row="'.$this->studio->project->id.'"', false)
            ->assertDontSee($editUrl, false);

        $approval = collect($dashboard->instance()->attention()['items'])->firstWhere('action', 'Rəyə bax');
        $this->assertSame(ApprovalResource::getUrl('index'), $approval['url']);

        // Layihə meneceri isə öz layihəsini aça bilir.
        $this->asStaff('project_manager');
        Livewire::test(Dashboard::class)->assertSee($editUrl, false);
    }

    public function test_attention_rows_without_a_link_hide_the_action_button(): void
    {
        $this->studio->stage->forceFill(['date_plan_end' => today()->addDay()])->save();

        $this->asStaff('accountant');
        $dashboard = Livewire::test(Dashboard::class);
        $items = collect($dashboard->instance()->attention()['items']);

        $stage = $items->firstWhere('title', 'Sabah: Eskiz');
        $this->assertNotNull($stage);
        $this->assertNull($stage['url'], 'Mühasib layihəni aça bilmir — mərhələ sətri keçidsiz olmalıdır.');

        $html = $dashboard->html();
        $this->assertSame($items->whereNotNull('url')->count(), substr_count($html, 'data-attention-action'));
    }

    /**
     * «Gecikmiş ödənişlər» kartı arxiv layihənin borcunu da sayır (FinanceSummary),
     * «Diqqət tələb edir» isə arxivi atırdı — kartda borc var, siyahıda yox.
     */
    public function test_overdue_payment_of_an_archived_project_matches_the_finance_tile(): void
    {
        $this->studio->otherProject->payments()->create([
            'title' => 'Arxiv borcu', 'amount' => 700, 'status' => 'pending', 'due_date' => today()->subDays(10),
        ]);
        $this->studio->otherProject->forceFill(['status' => 'archived'])->save();

        $this->asStaff('owner');
        $dashboard = Livewire::test(Dashboard::class)->instance();

        $rows = collect($dashboard->attention()['items'])->where('action', 'Ödənişə bax');
        $this->assertCount(1, $rows);
        $this->assertSame($this->studio->otherProject->name, $rows->first()['project']);

        $tile = collect($dashboard->financeTiles())->firstWhere('key', 'overdue');
        $this->assertSame('700 ₼', $tile['value']);
    }

    public function test_attention_badge_counts_every_punch_issue_not_only_the_listed_ones(): void
    {
        foreach (range(1, 9) as $i) {
            PunchListIssue::create([
                'project_id' => $this->studio->project->id,
                'title' => 'Qüsur '.$i,
                'responsible_user_id' => $this->studio->user('designer')->id,
            ]);
        }

        $this->asStaff('designer');
        $attention = Livewire::test(Dashboard::class)->instance()->attention();

        // 9 qüsur + StudioWorld-dakı gözləyən razılaşdırma; siyahı 6 sətirlə kəsilir.
        $this->assertSame(10, $attention['count']);
        $this->assertCount(6, $attention['items']);
    }

    public function test_today_tab_lists_todays_tasks_before_a_pile_of_overdue_ones(): void
    {
        foreach (range(1, 10) as $i) {
            $this->task('KOHNE-'.$i, 'designer', today()->subDays($i));
        }
        $today = $this->task('BUGUNUN-ISI', 'designer', today());

        $this->asStaff('owner');
        $tasks = Livewire::test(Dashboard::class)->instance()->todayTasks();

        $this->assertCount(8, $tasks);
        $this->assertSame($today->id, $tasks->first()->id);
    }

    public function test_meeting_rows_and_next_meeting_open_the_meeting_in_the_calendar(): void
    {
        $today = Meeting::create(['project_id' => $this->studio->project->id, 'title' => 'Moodboard', 'starts_at' => today()->setTime(16, 0)]);
        $next = Meeting::create(['project_id' => $this->studio->project->id, 'title' => 'Təqdimat', 'starts_at' => today()->addDays(3)->setTime(11, 0)]);
        $weekday = ['Bazar', 'Bazar ertəsi', 'Çərşənbə axşamı', 'Çərşənbə', 'Cümə axşamı', 'Cümə', 'Şənbə'][$next->starts_at->dayOfWeek];

        $this->asStaff('designer');

        Livewire::test(Dashboard::class)
            ->assertSee(e(Calendar::meetingUrl($today)), false)
            ->assertSeeInOrder(['Növbəti görüş', 'Bu gün, 16:00'])
            ->assertDontSee(e(Calendar::meetingUrl($next)), false);

        // Bu günkü görüş keçəndən sonra altlıq növbəti görüşün ÖZÜNƏ aparır.
        $this->travelTo(today()->setTime(17, 0));
        Livewire::test(Dashboard::class)
            ->assertSee(e(Calendar::meetingUrl($next)), false)
            ->assertSeeInOrder(['Növbəti görüş', $weekday.', 11:00']);

        $this->travelTo($next->starts_at->copy()->subDay()->setTime(9, 0));
        Livewire::test(Dashboard::class)->assertSeeInOrder(['Növbəti görüş', 'Sabah, 11:00']);
    }

    public function test_meetings_tab_hides_meetings_of_foreign_and_archived_projects(): void
    {
        $archived = Project::create([
            'client_id' => $this->studio->client->id, 'name' => 'Arxiv layihə', 'type' => 'apartment',
            'status' => 'archived', 'manager_user_id' => $this->studio->user('project_manager')->id,
        ]);
        $archived->members()->attach($this->studio->user('designer')->id, ['project_role' => 'designer']);

        Meeting::create(['project_id' => $this->studio->project->id, 'title' => 'OZ-GORUS', 'starts_at' => today()->setTime(15, 0)]);
        Meeting::create(['project_id' => $this->studio->otherProject->id, 'title' => 'YAD-GORUS', 'starts_at' => today()->setTime(12, 0)]);
        Meeting::create(['project_id' => $archived->id, 'title' => 'ARXIV-GORUS', 'starts_at' => today()->setTime(13, 0)]);

        $this->asStaff('designer');
        $this->assertSame(['OZ-GORUS'], Livewire::test(Dashboard::class)->instance()->todayMeetings()->pluck('title')->all());

        $this->asStaff('owner');
        $this->assertSame(['YAD-GORUS', 'OZ-GORUS'], Livewire::test(Dashboard::class)->instance()->todayMeetings()->pluck('title')->all());
    }

    public function test_finance_tiles_equal_the_finance_summary_for_this_month(): void
    {
        $project = $this->studio->project;
        $project->payments()->create(['title' => 'Ödənildi', 'amount' => 12500, 'status' => 'paid', 'paid_at' => now(), 'due_date' => today()]);
        $project->payments()->create(['title' => 'Keçən ay ödənildi', 'amount' => 999, 'status' => 'paid', 'paid_at' => now()->subMonthNoOverflow()]);
        $project->payments()->create(['title' => 'Gözlənilən', 'amount' => 8000.5, 'status' => 'pending', 'due_date' => today()->endOfMonth()]);
        $project->payments()->create(['title' => 'Gecikən', 'amount' => 2000, 'status' => 'pending', 'due_date' => today()->subDay()]);
        Expense::create(['category' => 'rent', 'amount' => 4200, 'date' => today(), 'status' => 'approved']);
        Expense::create(['category' => 'rent', 'amount' => 300, 'date' => today(), 'status' => 'rejected']);

        $figures = app(FinanceSummary::class)->forMonth(now());

        foreach (['owner', 'accountant'] as $role) {
            $this->asStaff($role);
            $tiles = collect(Livewire::test(Dashboard::class)->instance()->financeTiles())->keyBy('key');

            foreach (['received', 'expected', 'overdue', 'expenses'] as $key) {
                $value = (float) str_replace([' ', '₼'], '', $tiles[$key]['value']);
                $this->assertEqualsWithDelta($figures[$key], $value, 0.001, "$role: $key");
            }
        }

        foreach (['project_manager', 'designer', 'visualizer', 'procurement'] as $role) {
            $this->asStaff($role);
            $this->assertSame([], Livewire::test(Dashboard::class)->instance()->financeTiles(), $role);
        }
    }

    public function test_ticking_a_visible_but_read_only_task_is_refused_on_the_server(): void
    {
        // Mühasibə tapşırıq təyin olunub (görür), amma Tapşırıq = Baxış — dəyişə bilməz.
        $task = $this->task('MUHASIBIN-ISI', 'accountant', today());

        $this->asStaff('accountant');
        $dashboard = Livewire::test(Dashboard::class)->assertSee('MUHASIBIN-ISI');

        $this->assertContains($task->id, $dashboard->instance()->todayTasks()->modelKeys());
        $dashboard->assertDontSee('wire:click="completeTask('.$task->id.')"', false)
            ->call('completeTask', $task->id)
            ->assertNotified('Tapşırıq tamamlanmadı');

        $this->assertSame(TaskStatus::Todo, $task->fresh()->status);
    }

    public function test_create_task_button_opens_the_task_create_page(): void
    {
        $this->asStaff('owner');
        $this->assertSame(
            TaskResource::getUrl('create'),
            Livewire::test(Dashboard::class)->instance()->createTaskUrl(),
        );

        // Mühasib tapşırıq yarada bilmir — düymə yoxdur.
        $this->visit('accountant')->assertDontSee('data-action="create-task"', false);
    }

    public function test_empty_states_and_nameless_user(): void
    {
        $user = User::create([
            'name' => '', 'email' => 'yeni@alfa.test', 'password' => 'secret123', 'role' => 'designer', 'is_active' => true,
        ]);

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        AccessMatrix::flushCache();

        $this->actingAs($user)->get(route('filament.app.pages.dashboard'))
            ->assertOk()
            ->assertSee('Salam, İstifadəçi!')
            ->assertSee('Hazırda diqqət tələb edən iş yoxdur.')
            ->assertSee('Aktiv layihə yoxdur.')
            ->assertSee('Bu gün üçün tapşırıq yoxdur.')
            ->assertSee('Bu gün görüş yoxdur.')
            ->assertSee('planlaşdırılmayıb')
            ->assertDontSee('data-attention-count', false);
    }

    public function test_project_without_stages_manager_or_deadline_and_hidden_projects(): void
    {
        $bare = Project::create(['client_id' => $this->studio->client->id, 'name' => 'BOS-LAYIHE', 'type' => 'apartment', 'status' => 'active']);
        Project::create(['client_id' => $this->studio->client->id, 'name' => 'ARXIV-LAYIHE', 'type' => 'apartment', 'status' => 'archived']);
        Project::create(['client_id' => $this->studio->client->id, 'name' => 'DAYANAN-LAYIHE', 'type' => 'apartment', 'status' => 'on_hold']);
        $deleted = Project::create(['client_id' => $this->studio->client->id, 'name' => 'SILINMIS-LAYIHE', 'type' => 'apartment', 'status' => 'active']);
        $deleted->delete();

        $this->asStaff('owner');
        $dashboard = Livewire::test(Dashboard::class);
        $names = $dashboard->instance()->activeProjects()->pluck('name');

        $this->assertContains('BOS-LAYIHE', $names);
        $this->assertNotContains('ARXIV-LAYIHE', $names);
        $this->assertNotContains('DAYANAN-LAYIHE', $names);
        $this->assertNotContains('SILINMIS-LAYIHE', $names);

        $dashboard->assertSeeInOrder(['BOS-LAYIHE', 'Hazırlıq 0%', '—', '—', '—'])
            ->assertSee('data-deadline-tone="muted"', false);

        // «Öz layihələri» rolu üzvü olmadığı layihəni görmür.
        $this->asStaff('designer');
        $this->assertSame(
            [$this->studio->project->id],
            Livewire::test(Dashboard::class)->instance()->activeProjects()->modelKeys(),
        );
        $this->assertNotNull($bare->id);
    }

    public function test_day_boundaries_around_midnight(): void
    {
        $this->studio->project->forceFill(['deadline' => today()->addDays(3)])->save();
        $this->studio->otherProject->forceFill(['deadline' => today()->addDays(4)])->save();
        $this->studio->stage->forceFill(['date_plan_end' => today()->addDay()])->save();
        $todayTask = $this->task('BUGUN-BITIR', 'designer', today());
        $tomorrowTask = $this->task('SABAH-BITIR', 'designer', today()->addDay());

        $this->travelTo(today()->setTime(23, 59, 59));
        $this->asStaff('owner');
        $dashboard = Livewire::test(Dashboard::class);
        $ids = $dashboard->instance()->todayTasks()->modelKeys();

        $this->assertContains($todayTask->id, $ids);
        $this->assertNotContains($tomorrowTask->id, $ids);
        $this->assertNotNull(collect($dashboard->instance()->attention()['items'])->firstWhere('title', 'Sabah: Eskiz'));
        $dashboard->assertSee('data-deadline-tone="warning"', false)->assertSee('data-deadline-tone="normal"', false);

        // Gecə yarısından bir saniyə sonra: dünənki iş gecikib, sabahkı bu günündür.
        $this->travelTo(today()->addDay()->setTime(0, 0, 1));
        $this->asStaff('owner');
        $dashboard = Livewire::test(Dashboard::class);
        $tasks = $dashboard->instance()->todayTasks()->keyBy('id');

        $this->assertTrue($tasks->has($tomorrowTask->id));
        $this->assertTrue($tasks->has($todayTask->id));
        $this->assertSame($tomorrowTask->id, $tasks->keys()->first(), 'Bu günün işi gecikmişdən öndə olmalıdır.');
        $dashboard->assertSee('Gecikib · ')->assertSee('Bu gün: Eskiz');

        $overdue = collect($dashboard->instance()->attention()['items'])->firstWhere('title', 'BUGUN-BITIR');
        $this->assertSame('danger', $overdue['tone']);
    }

    // ── Köməkçilər ───────────────────────────────────────────────────────────

    private function richData(): void
    {
        $project = $this->studio->project;
        $project->forceFill(['deadline' => today()->addDays(2)])->save();
        $project->members()->attach($this->studio->user('visualizer')->id, ['project_role' => 'visualizer']);
        $project->payments()->create(['title' => 'Gecikən', 'amount' => 2000, 'status' => 'pending', 'due_date' => today()->subDays(3)]);
        $this->studio->stage->forceFill(['date_plan_end' => today()->addDay()])->save();

        foreach (['designer', 'visualizer', 'procurement', 'accountant', 'project_manager'] as $role) {
            $this->task('BUGUN-'.$role, $role, today());
            $this->task('GECIKMIS-'.$role, $role, today()->subDays(2));
        }

        Meeting::create(['project_id' => $project->id, 'title' => 'Bugünkü görüş', 'starts_at' => today()->setTime(16, 0), 'participants' => [$this->studio->user('designer')->id]]);
        Meeting::create(['project_id' => $project->id, 'title' => 'Növbəti', 'starts_at' => today()->addDays(4)->setTime(11, 0)]);

        Brief::create(['project_id' => $project->id, 'status' => 'submitted', 'submitted_at' => now()->subDay()]);

        PunchListIssue::create(['project_id' => $project->id, 'title' => 'Qüsur', 'responsible_user_id' => $this->studio->user('designer')->id, 'due_date' => today()->subDay()]);

        $deliverable = Deliverable::create(['project_id' => $project->id, 'stage_id' => $this->studio->stage->id, 'type' => DeliverableType::cases()[0]->value, 'title' => 'Render']);
        $deliverable->versions()->create(['version_number' => 1, 'file_path' => 'materials/render.jpg', 'status' => 'draft']);

        Expense::create(['category' => 'rent', 'amount' => 4200, 'date' => today(), 'status' => 'approved']);
    }

    private function task(string $title, string $role, mixed $deadline): Task
    {
        return Task::create([
            'project_id' => $this->studio->project->id,
            'stage_id' => $this->studio->stage->id,
            'title' => $title,
            'status' => 'todo',
            'deadline' => $deadline,
            'assignee_user_id' => $this->studio->user($role)->id,
        ]);
    }

    private function as(string $role): self
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        AccessMatrix::flushCache();

        return $this->actingAs($this->studio->user($role));
    }

    private function asStaff(string $role): User
    {
        $this->as($role);
        Filament::setCurrentPanel('app');

        return $this->studio->user($role);
    }

    private function visit(string $role): TestResponse
    {
        return $this->as($role)->get(route('filament.app.pages.dashboard'));
    }
}
