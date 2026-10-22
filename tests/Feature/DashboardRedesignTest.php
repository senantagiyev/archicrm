<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\ProjectResource;
use App\Models\Meeting;
use App\Models\Task;
use App\Models\User;
use App\Support\AccessMatrix;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Livewire;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * «İcmal» (sahibkarın 2026-10-22 dizaynı): salamlama və düymələr, real
 * məlumatdan «Diqqət tələb edir», rola görə «Bu gün» və «Maliyyə · Bu ay».
 */
class DashboardRedesignTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $studio;

    protected function setUp(): void
    {
        parent::setUp();

        AccessMatrix::flushCache();
        $this->studio = StudioWorld::make('alfa');
    }

    public function test_greeting_and_create_buttons_render(): void
    {
        $response = $this->visit('owner');

        $response->assertOk()
            ->assertSee('Salam, Alfa!')
            ->assertSee('Bu gün büroda nə baş verir?')
            ->assertSee('data-action="create-project"', false)
            ->assertSee('data-action="create-task"', false)
            ->assertSee(ProjectResource::getUrl('create'), false)
            ->assertSee('Diqqət tələb edir')
            ->assertSee('Aktiv layihələr')
            ->assertSee('Bu gün');
    }

    public function test_create_project_button_follows_the_project_policy(): void
    {
        // Dizayner layihə aça bilmir (Layihələr = Redaktə), tapşırıq isə yarada bilir.
        $this->visit('designer')
            ->assertOk()
            ->assertDontSee('data-action="create-project"', false)
            ->assertSee('data-action="create-task"', false);
    }

    public function test_attention_items_come_from_real_data_with_the_right_actions(): void
    {
        $this->inStudio(function (): void {
            $this->studio->project->payments()->create([
                'title' => 'İkinci hissə', 'amount' => 2000, 'status' => 'pending', 'due_date' => today()->subDays(3),
            ]);
            $this->studio->stage->forceFill(['date_plan_end' => today()->addDay()])->save();
        });

        $this->asStaff('owner');
        $attention = Livewire::test(Dashboard::class)->instance()->attention();
        $rows = collect($attention['items']);

        $payment = $rows->firstWhere('action', 'Ödənişə bax');
        $this->assertNotNull($payment, 'Gecikmiş ödəniş sətri yoxdur.');
        $this->assertSame('danger', $payment['tone']);
        $this->assertSame('Ödəniş 3 gün gecikir', $payment['title']);
        $this->assertStringContainsString('2 000 ₼', $payment['description']);
        $this->assertSame($this->studio->project->name, $payment['project']);

        $stage = $rows->firstWhere('title', 'Sabah: Eskiz');
        $this->assertNotNull($stage, 'Sabah bitən mərhələ sətri yoxdur.');
        $this->assertSame('warning', $stage['tone']);
        $this->assertSame('Layihəni aç', $stage['action']);
        $this->assertSame(ProjectResource::getUrl('edit', ['record' => $this->studio->project]), $stage['url']);

        // StudioWorld-dakı gözləyən razılaşdırma.
        $this->assertNotNull($rows->firstWhere('action', 'Rəyə bax'), 'Müştəri rəyi sətri yoxdur.');

        // Gecikmişlər (qırmızı) yaxınlaşanlardan (narıncı) öndədir.
        $this->assertSame('danger', $rows->first()['tone']);
        $this->assertSame(3, $attention['count']);

        Livewire::test(Dashboard::class)
            ->assertSee('Ödəniş 3 gün gecikir')
            ->assertSee('Ödənişə bax')
            ->assertSee('Sabah: Eskiz')
            ->assertSee('Rəyə bax');
    }

    public function test_designer_sees_only_own_tasks_today_and_no_finance(): void
    {
        [$own, $colleagues] = $this->inStudio(fn (): array => [
            $this->task('DIZAYNERIN-OZ-ISI', $this->studio->user('designer')),
            $this->task('HEMKARIN-ISI', $this->studio->user('procurement')),
        ]);

        $this->asStaff('designer');
        $dashboard = Livewire::test(Dashboard::class);
        $ids = $dashboard->instance()->todayTasks()->modelKeys();

        $this->assertContains($own->id, $ids);
        $this->assertNotContains($colleagues->id, $ids, 'Dizayner həmkarının tapşırığını görməməlidir.');
        $this->assertFalse($dashboard->instance()->showsFinance());
        $this->assertSame([], $dashboard->instance()->financeTiles());

        $html = $this->visit('designer')->assertOk()->getContent();
        $this->assertStringContainsString('DIZAYNERIN-OZ-ISI', $html);
        $this->assertStringNotContainsString('HEMKARIN-ISI', $html);
        $this->assertStringNotContainsString('Daxil olan ödənişlər', $html);
        $this->assertStringNotContainsString('Ödənişə bax', $html);
    }

    public function test_owner_sees_every_task_today_with_the_assignee(): void
    {
        $this->inStudio(fn () => $this->task('HEMKARIN-ISI', $this->studio->user('procurement')));

        $this->visit('owner')
            ->assertSee('HEMKARIN-ISI')
            ->assertSee('AP'); // «Alfa procurement» avatarı
    }

    public function test_owner_and_accountant_see_finance_tiles_but_project_manager_does_not(): void
    {
        $this->inStudio(function (): void {
            $this->studio->project->payments()->create([
                'title' => 'Avans 2', 'amount' => 12500, 'status' => 'paid', 'paid_at' => now(), 'due_date' => today(),
            ]);
            $this->studio->project->payments()->create([
                'title' => 'Gecikən', 'amount' => 2000, 'status' => 'pending', 'due_date' => today()->subDays(5),
            ]);
        });

        foreach (['owner', 'accountant'] as $role) {
            $this->asStaff($role);
            $tiles = collect(Livewire::test(Dashboard::class)->instance()->financeTiles())->keyBy('key');

            $this->assertSame(['received', 'expected', 'overdue', 'expenses'], $tiles->keys()->all(), $role);
            $this->assertSame('12 500 ₼', $tiles['received']['value'], $role);
            $this->assertSame('2 000 ₼', $tiles['overdue']['value'], $role);
            $this->assertSame('danger', $tiles['overdue']['tone'], $role);
        }

        $this->visit('owner')
            ->assertSee('Daxil olan ödənişlər')
            ->assertSee('Gözlənilən ödənişlər')
            ->assertSee('Gecikmiş ödənişlər')
            ->assertSee('Xərclər')
            ->assertSee('12 500 ₼');

        // Studiyanın ümumi rəqəmləri «öz layihələri» olan rola göstərilmir.
        $this->visit('project_manager')->assertOk()->assertDontSee('Daxil olan ödənişlər');
    }

    public function test_view_helpers_that_take_models_are_not_callable_from_the_browser(): void
    {
        $this->asStaff('designer');

        $this->expectException(MethodNotFoundException::class);

        Livewire::test(Dashboard::class)->call('currentStage', $this->studio->otherProject->id);
    }

    public function test_ticking_the_circle_completes_the_task(): void
    {
        [$own, $colleagues] = $this->inStudio(fn (): array => [
            $this->task('TAMAMLANACAQ', $this->studio->user('designer')),
            $this->task('YAD-TAPSIRIQ', $this->studio->user('procurement')),
        ]);

        $this->asStaff('designer');

        Livewire::test(Dashboard::class)
            ->assertSee('TAMAMLANACAQ')
            ->call('completeTask', $own->id)
            ->assertDontSee('TAMAMLANACAQ');

        $this->assertSame(TaskStatus::Done, $own->fresh()->status);
        $this->assertNotNull($own->fresh()->completed_at);

        // Görünməyən (həmkarın) tapşırığın id-si göndərilsə də dəyişmir.
        Livewire::test(Dashboard::class)->call('completeTask', $colleagues->id);
        $this->assertSame(TaskStatus::Todo, $colleagues->fresh()->status);
    }

    public function test_meetings_tab_lists_todays_meetings_and_the_next_one(): void
    {
        $this->travelTo(today()->setTime(9, 0));

        $this->inStudio(function (): void {
            Meeting::create([
                'project_id' => $this->studio->project->id,
                'title' => 'Müştəri ilə moodboard görüşü',
                'starts_at' => today()->setTime(16, 0),
                'ends_at' => today()->setTime(17, 0),
                'participants' => [$this->studio->user('designer')->id],
            ]);
            Meeting::create([
                'project_id' => $this->studio->otherProject->id,
                'title' => 'YAD-LAYIHE-GORUSU',
                'starts_at' => today()->setTime(12, 0),
            ]);
        });

        $this->asStaff('designer');
        $dashboard = Livewire::test(Dashboard::class);

        $this->assertSame(['Müştəri ilə moodboard görüşü'], $dashboard->instance()->todayMeetings()->pluck('title')->all());

        $dashboard->assertSee('Görüşlər')
            ->assertSee('Müştəri ilə moodboard görüşü')
            ->assertSee('16:00–17:00')
            ->assertSee('Növbəti görüş')
            ->assertSee('Bu gün, 16:00')
            ->assertDontSee('YAD-LAYIHE-GORUSU');
    }

    // ── Köməkçilər ───────────────────────────────────────────────────────────

    private function task(string $title, User $assignee): Task
    {
        return Task::create([
            'project_id' => $this->studio->project->id,
            'stage_id' => $this->studio->stage->id,
            'title' => $title,
            'status' => 'todo',
            'deadline' => today(),
            'assignee_user_id' => $assignee->id,
        ]);
    }

    private function inStudio(callable $callback): mixed
    {
        return value($callback);
    }

    private function asStaff(string $role): User
    {
        $user = $this->studio->user($role);

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        AccessMatrix::flushCache();
        $this->actingAs($user);
        Filament::setCurrentPanel('app');

        return $user;
    }

    private function visit(string $role): TestResponse
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        AccessMatrix::flushCache();

        return $this->actingAs($this->studio->user($role))->get(route('filament.app.pages.dashboard'));
    }
}
