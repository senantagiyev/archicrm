<?php

namespace Tests\Feature;

use App\Enums\AccessLevel;
use App\Enums\Domain;
use App\Enums\TaskStatus;
use App\Filament\Pages\TaskPlanner;
use App\Filament\Resources\TaskResource;
use App\Filament\Resources\TaskResource\Pages\ListTasks;
use App\Models\Role;
use App\Models\Task;
use App\Support\AccessMatrix;
use Database\Seeders\RoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * «Tapşırıqlar» — tək modul (sahibkar, 2026-10-22, bənd 7): siyahı və lövhə
 * (əvvəlki «Tapşırıq planı») eyni səhifədədir. Lövhə: studiya izolyasiyası,
 * icazə, «yalnız mənim» filtri, status qruplaşması; köhnə ünvan lövhəyə
 * yönləndirir və naviqasiyada ayrıca bənd yoxdur.
 */
class TaskBoardTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $alfa;

    private StudioWorld $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->alfa = StudioWorld::make('alfa');
        $this->beta = StudioWorld::make('beta');
    }

    private function makeTask(StudioWorld $world, string $title, array $attributes = []): Task
    {
        return value(fn () => Task::create(array_merge([
            'project_id' => $world->project->id,
            'stage_id' => $world->stage->id,
            'title' => $title,
            'status' => TaskStatus::Todo->value,
            'assignee_user_id' => $world->user('designer')->id,
        ], $attributes)));
    }

    private function boardUrl(): string
    {
        return route('filament.app.resources.tasks.index', ['display' => ListTasks::DISPLAY_BOARD]);
    }

    private function enter(string $role): void
    {
        $this->actingAs($this->alfa->user($role));
        Filament::setCurrentPanel('app');
        AccessMatrix::flushCache();
    }

    // ------------------------------------------------------- bir modul

    public function test_the_board_lives_inside_the_tasks_page(): void
    {
        $this->makeTask($this->alfa, 'Lövhədəki iş', ['status' => TaskStatus::InProgress->value]);
        $this->enter('owner');

        Livewire::test(ListTasks::class)
            ->assertActionExists('showBoard')
            ->assertActionExists('showList')
            ->callAction('showBoard')
            ->assertSet('display', ListTasks::DISPLAY_BOARD)
            ->assertSee('Lövhədəki iş')
            ->assertSee(TaskStatus::InProgress->label())
            ->callAction('showList')
            ->assertSet('display', ListTasks::DISPLAY_LIST);
    }

    public function test_the_old_planner_url_redirects_to_the_board_and_is_not_in_navigation(): void
    {
        $this->actingAs($this->alfa->user('owner'))
            ->get(route('filament.app.pages.task-planner'))
            ->assertRedirect(TaskPlanner::boardUrl());

        $this->assertFalse(TaskPlanner::shouldRegisterNavigation());
    }

    // ------------------------------------------------------- studiya izolyasiyası

    // ---------------------------------------------------------------- icazə

    public function test_a_role_without_the_stages_and_tasks_domain_cannot_open_the_board(): void
    {
        $role = Role::create([
            'key' => 'koordinatorsuz',
            'name' => 'Koordinatorsuz rol',
            'levels' => [
                Domain::Projects->value => AccessLevel::View->value,
                Domain::StagesTasks->value => AccessLevel::None->value,
            ],
            'own_projects_only' => false,
            'is_system' => false,
            'active' => true,
        ]);

        $user = $this->alfa->user('designer');
        $user->forceFill(['role_id' => $role->id])->save();
        AccessMatrix::flushCache();

        $this->assertNotSame(200, $this->actingAs($user->fresh())->get($this->boardUrl())->status());
        $this->assertNotSame(200, $this->actingAs($user->fresh())->get(route('filament.app.pages.task-planner'))->status());
        $this->assertFalse(TaskPlanner::canAccess());
    }

    public function test_a_role_with_view_access_can_open_the_board(): void
    {
        $this->actingAs($this->alfa->user('accountant'))
            ->get($this->boardUrl())
            ->assertOk();
    }

    // ---------------------------------------------------------------- filtr

    public function test_the_mine_filter_keeps_only_the_current_users_tasks(): void
    {
        $owner = $this->alfa->user('owner');

        $this->makeTask($this->alfa, 'Sahibkarın tapşırığı', ['assignee_user_id' => $owner->id]);
        $this->makeTask($this->alfa, 'Dizaynerin tapşırığı');
        $this->enter('owner');

        Livewire::withQueryParams(['display' => ListTasks::DISPLAY_BOARD])
            ->test(ListTasks::class)
            ->assertSee('Sahibkarın tapşırığı')
            ->assertSee('Dizaynerin tapşırığı')
            ->set('boardScope', 'mine')
            ->assertSee('Sahibkarın tapşırığı')
            ->assertDontSee('Dizaynerin tapşırığı');
    }

    /**
     * Sıravi işçi (dizayner — matrisdə «Edit, own») lövhədə yalnız ÖZ
     * tapşırıqlarını görür: həmkarın işi və üzvü olmadığı layihənin işi
     * görünmür (TaskResource::scopeToVisibleTasks — siyahı ilə eyni qayda).
     */
    public function test_board_shows_only_the_users_visible_tasks(): void
    {
        $this->makeTask($this->alfa, 'Dizaynerin tapşırığı');
        $this->makeTask($this->alfa, 'Sahibkarın tapşırığı', [
            'assignee_user_id' => $this->alfa->user('owner')->id,
        ]);

        $foreignStage = value(fn () => $this->alfa->otherProject->stages()->create(['name' => 'Eskiz', 'position' => 1]),
        );

        $this->makeTask($this->alfa, 'Yad layihənin tapşırığı', [
            'project_id' => $this->alfa->otherProject->id,
            'stage_id' => $foreignStage->id,
        ]);

        $response = $this->actingAs($this->alfa->user('designer'))->get($this->boardUrl());

        $response->assertOk();
        $response->assertSee('Dizaynerin tapşırığı', false);
        $response->assertDontSee('Sahibkarın tapşırığı', false);
        $response->assertDontSee('Yad layihənin tapşırığı', false);
    }

    // ---------------------------------------------------------------- qruplaşma

    public function test_tasks_are_grouped_by_status_and_overdue_ones_are_marked(): void
    {
        $this->makeTask($this->alfa, 'Gecikmiş iş', [
            'assignee_user_id' => $this->alfa->user('owner')->id,
            'deadline' => now()->subWeek(),
        ]);
        $this->makeTask($this->alfa, 'İşdə olan', [
            'assignee_user_id' => $this->alfa->user('owner')->id,
            'status' => TaskStatus::InProgress->value,
        ]);
        $this->enter('owner');

        $groups = (new ListTasks)->getGroupedTasks();

        $this->assertContains('Gecikmiş iş', $groups[TaskStatus::Todo->value]->pluck('title')->all());
        $this->assertSame(['İşdə olan'], $groups[TaskStatus::InProgress->value]->pluck('title')->all());
        $this->assertArrayNotHasKey(TaskStatus::Cancelled->value, $groups);

        $response = $this->get($this->boardUrl());
        $response->assertOk();
        $response->assertSee('gecikib', false);
    }

    /** Kart redaktə hüququ olana tapşırığın səhifəsinə keçid verir. */
    public function test_board_cards_link_to_the_task_for_editors_only(): void
    {
        $task = $this->makeTask($this->alfa, 'Keçidli iş', ['assignee_user_id' => $this->alfa->user('owner')->id]);

        $this->enter('owner');
        $this->assertSame(TaskResource::getUrl('edit', ['record' => $task]), (new ListTasks)->boardTaskUrl($task));

        $this->enter('accountant');
        $this->assertNull((new ListTasks)->boardTaskUrl($task));
    }
}
