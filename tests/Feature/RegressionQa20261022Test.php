<?php

namespace Tests\Feature;

use App\Enums\AccessLevel;
use App\Enums\Domain;
use App\Enums\StaffRole;
use App\Filament\Pages\Calendar;
use App\Filament\Pages\TaskPlanner;
use App\Filament\Resources\ClientResource;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\RoleResource\Pages\EditRole;
use App\Models\AutomationRule;
use App\Models\DiaryEntry;
use App\Models\Invoice;
use App\Models\Meeting;
use App\Models\Role;
use App\Models\User;
use App\Notifications\AutomationAlert;
use App\Services\Procurement\ProcurementFileService;
use App\Support\AccessMatrix;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportRedirects\SupportRedirects;
use Livewire\Livewire;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * QA (2026-10-22, agent 3): icazələr + bu raundun regressiyası — silinmiş
 * modullar, vahid rol modeli, studiyasız sistemdə məlumat sərhədləri.
 */
class RegressionQa20261022Test extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $world;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        AccessMatrix::flushCache();
        $this->world = StudioWorld::make('qa3');
    }

    protected function tearDown(): void
    {
        AccessMatrix::flushCache();

        parent::tearDown();
    }

    // ─────────────── 1. Silinmiş modullar ───────────────

    public function test_removed_module_urls_are_gone_and_the_old_planner_redirects_to_the_board(): void
    {
        $this->asStaff('owner');
        $admin = config('app.admin_path');

        foreach (['purchase-orders', 'suppliers', 'time-entries', 'meetings', 'tenants', 'profitability'] as $slug) {
            $this->get("/{$admin}/{$slug}")->assertNotFound();
        }

        foreach (['meetings', 'purchase-orders', 'suppliers', 'time-entries', 'tenants'] as $resource) {
            $this->assertFalse(Route::has("filament.app.resources.{$resource}.index"), "«{$resource}» marşrutu qalıb.");
        }
        $this->assertFalse(Route::has('filament.app.pages.profitability'));

        $this->get("/{$admin}/task-planner")->assertRedirect(TaskPlanner::boardUrl());
    }

    /** Sahibkar hər bölməni görür — silinmiş modul qalsaydı, onda görünərdi. */
    public function test_navigation_has_no_entries_for_removed_modules(): void
    {
        foreach (['owner'] as $role) {
            $this->asStaff($role);

            $labels = collect(Filament::getNavigation())
                ->flatMap(fn (NavigationGroup $group) => collect($group->getItems())
                    ->flatMap(fn (NavigationItem $item) => [$item->getLabel(), ...collect($item->getChildItems())->map(fn (NavigationItem $child) => $child->getLabel())->all()]))
                ->all();

            foreach (['Görüşlər', 'Tapşırıq planı', 'Satınalma sifarişləri', 'Təchizatçılar', 'Vaxt uçotu', 'Rentabellik', 'Studiyalar'] as $removed) {
                $this->assertNotContains($removed, $labels, "{$role}: «{$removed}» menyuda qalıb.");
            }
        }
    }

    public function test_clients_are_reachable_under_projects_exactly_for_roles_that_may_view_clients(): void
    {
        // Menyu bir sorğuda bir dəfə qurulur — strukturu bir rolda yoxlayırıq
        // (sahibkar deyil: mühasibdə Müştərilər = Baxış).
        $this->asStaff('accountant');
        $projectsItem = collect(Filament::getNavigation())
            ->flatMap(fn (NavigationGroup $group) => $group->getItems())
            ->first(fn (NavigationItem $item) => $item->getLabel() === 'Layihələr');
        $this->assertContains('Müştərilər', collect($projectsItem?->getChildItems() ?? [])->map(fn (NavigationItem $item) => $item->getLabel())->all());

        foreach (['owner' => true, 'project_manager' => true, 'designer' => true, 'accountant' => true, 'visualizer' => false, 'procurement' => false] as $role => $expected) {
            $this->asStaff($role);

            $this->assertSame($expected, ClientResource::shouldRegisterNavigation() && ClientResource::canAccess(), "{$role}: «Müştərilər» görünməsi səhvdir.");
            $this->get(ClientResource::getUrl('index'))->assertStatus($expected ? 200 : 403);
        }
    }

    // ─────────────── 2. Rollar ───────────────

    public function test_each_built_in_role_row_assigned_through_role_id_gives_exactly_the_const_matrix(): void
    {
        foreach (AccessMatrix::systemRoles() as $key => $definition) {
            $row = Role::query()->where('key', $key)->sole();
            $user = $this->world->user($key);
            $user->forceFill(['role_id' => $row->id])->save();
            AccessMatrix::flushCache();

            foreach (Domain::cases() as $domain) {
                $this->assertSame(
                    $definition['levels'][$domain->value] ?? 0,
                    AccessMatrix::level($user->fresh(), $domain)->value,
                    "{$key} / {$domain->value} əvvəlki matrisdən fərqlənir."
                );
            }

            $this->assertSame($definition['own'], AccessMatrix::requiresOwnProject($user->fresh()), "{$key}: «yalnız öz layihələri» dəyişib.");
            $this->assertSame(StaffRole::from($key), $row->baseStaffRole());
        }
    }

    public function test_the_only_governing_role_cannot_be_deactivated_or_downgraded(): void
    {
        $owner = $this->asStaff('owner');
        $ownerRole = Role::query()->where('key', 'owner')->sole();

        try {
            $ownerRole->update(['active' => false]);
            $this->fail('Yeganə idarəetmə rolu deaktiv edildi.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('yeganə roldur', $e->getMessage());
        }

        $levels = $ownerRole->levels;
        $levels[Domain::OwnerDashboard->value] = AccessLevel::View->value;

        try {
            $ownerRole->fresh()->update(['levels' => $levels]);
            $this->fail('Yeganə idarəetmə rolunun səviyyəsi endirildi.');
        } catch (\RuntimeException) {
        }

        // Paneldən də: bildiriş, rol dəyişmir, sahibkar girişini saxlayır.
        Livewire::actingAs($owner)
            ->test(EditRole::class, ['record' => $ownerRole->getKey()])
            ->fillForm(['active' => false])
            ->call('save');

        AccessMatrix::flushCache();
        $this->assertTrue($ownerRole->fresh()->active);
        $this->assertTrue(AccessMatrix::allows($owner->fresh(), Domain::OwnerDashboard, AccessLevel::Full));

        // Başqa rol idarəetmə hüququ ilə aktiv işçidə varsa — icazə verilir.
        $director = Role::create([
            'key' => Role::generateKey('Direktor'),
            'name' => 'Direktor',
            'levels' => $ownerRole->levels,
            'own_projects_only' => false,
            'is_system' => false,
            'active' => true,
        ]);
        $this->world->user('accountant')->forceFill(['role_id' => $director->id, 'role' => StaffRole::Owner->value])->save();

        $ownerRole->fresh()->update(['active' => false]);
        $this->assertFalse($ownerRole->fresh()->active);
    }

    public function test_a_non_governing_role_is_deactivated_freely_and_its_holders_lose_access(): void
    {
        $this->asStaff('owner');
        $designerRole = Role::query()->where('key', 'designer')->sole();

        $designerRole->update(['active' => false]);
        AccessMatrix::flushCache();

        foreach (Domain::cases() as $domain) {
            $this->assertSame(AccessLevel::None, AccessMatrix::level($this->world->user('designer')->fresh(), $domain));
        }
    }

    public function test_a_user_whose_assigned_role_row_vanished_gets_no_access(): void
    {
        $director = Role::create([
            'key' => Role::generateKey('Direktor'),
            'name' => 'Direktor',
            'levels' => array_fill_keys(array_map(fn (Domain $d) => $d->value, Domain::cases()), AccessLevel::Full->value),
            'own_projects_only' => false,
            'is_system' => false,
            'active' => true,
        ]);
        $user = $this->world->user('visualizer');
        $user->forceFill(['role_id' => $director->id, 'role' => StaffRole::Owner->value])->save();

        // Bazada itmiş sətrə göstərən `role_id` (FK yoxlaması testin
        // tranzaksiyasının sonuna təxirə salınır, o isə geri qaytarılır).
        DB::statement('PRAGMA defer_foreign_keys = ON');
        DB::table('users')->where('id', $user->id)->update(['role_id' => 999999]);
        AccessMatrix::flushCache();

        $user = $user->fresh();
        $this->assertSame(999999, $user->role_id);
        $this->assertNull(Role::effectiveFor($user));

        foreach (Domain::cases() as $domain) {
            $this->assertSame(AccessLevel::None, AccessMatrix::level($user, $domain), "İtmiş rol {$domain->value} hüququ verdi.");
        }
    }

    // ─────────────── 3. Məlumat sərhədləri ───────────────

    public function test_portal_customer_gets_404_on_every_project_route_of_another_client(): void
    {
        $foreign = $this->world->otherProject;
        $this->actingAs($this->world->portalUser, 'customer');

        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();

            if (! str_starts_with($name, 'portal.') || ! in_array('GET', $route->methods(), true) || ! in_array('project', $route->parameterNames(), true)) {
                continue;
            }

            $parameters = collect($route->parameterNames())
                ->mapWithKeys(fn (string $parameter) => [$parameter => $parameter === 'project' ? $foreign->id : 1])
                ->all();

            $status = $this->get(route($name, $parameters))->getStatusCode();

            $this->assertContains($status, [403, 404], "{$name}: yad müştərinin layihəsi {$status} qaytardı.");
            $checked++;
        }

        $this->assertGreaterThan(15, $checked, 'Portal marşrutları tapılmadı.');
    }

    public function test_portal_customer_cannot_reach_another_clients_records_through_its_own_project(): void
    {
        Notification::fake();

        $mine = $this->world->project;
        $foreign = $this->world->otherProject;
        $service = app(ProcurementFileService::class);
        Storage::disk('local')->put('procurement-files/yad.pdf', '%PDF-1.4 yad');
        $foreignFile = $service->create($foreign, ['title' => 'Yad', 'files' => ['procurement-files/yad.pdf']], $this->world->user('owner'));
        $service->send($foreignFile->fresh(), $this->world->user('owner'));
        $foreignFile->refresh();

        $foreignEntry = DiaryEntry::create([
            'project_id' => $foreign->id,
            'author_user_id' => $this->world->user('owner')->id,
            'kind' => 'visit',
            'body' => 'Yad səfər',
            'status' => 'new',
            'photos' => ['diary-photos/yad.jpg'],
            'published_at' => now()->subDay(),
        ]);
        $foreignFileRecord = $this->world->sharedFile->replicate()->fill(['project_id' => $foreign->id]);
        $foreignFileRecord->save();
        $foreignApproval = $foreignFile->approvals()->sole();

        $this->actingAs($this->world->portalUser, 'customer');

        $this->get(route('portal.procurement.download', [$mine->id, $foreignFile->id, $foreignFile->sent_version_id, 0]))->assertNotFound();
        $this->get(route('portal.diary.photo', [$mine->id, $foreignEntry->id, 0]))->assertNotFound();
        $this->get(route('portal.files.download', [$mine->id, $foreignFileRecord->id]))->assertNotFound();
        $this->post(route('portal.approvals.decide', $foreignApproval), ['decision' => 'approve'])->assertNotFound();

        $this->assertSame('sent', $foreignFile->fresh()->status->value);
    }

    public function test_own_projects_roles_do_not_find_foreign_projects_in_global_search(): void
    {
        foreach (['project_manager', 'designer', 'visualizer', 'procurement'] as $role) {
            $this->asStaff($role);

            $titles = ProjectResource::getGlobalSearchResults('layihə')->map(fn ($result) => $result->title)->all();

            if ($role !== 'visualizer') {
                $this->assertContains($this->world->project->name, $titles, "{$role}: öz layihəsi axtarışda yoxdur.");
            }
            $this->assertNotContains($this->world->otherProject->name, $titles, "{$role}: yad layihə axtarışda göründü.");
        }

        $this->asStaff('owner');
        $this->assertContains($this->world->otherProject->name, ProjectResource::getGlobalSearchResults('layihə')->map(fn ($result) => $result->title)->all());
    }

    public function test_own_projects_roles_do_not_see_foreign_meetings_in_the_calendar_feed(): void
    {
        $start = now()->startOfMonth();
        Meeting::create(['project_id' => $this->world->project->id, 'title' => 'Öz görüş', 'starts_at' => $start->copy()->addDays(3)->setTime(10, 0)]);
        Meeting::create(['project_id' => $this->world->otherProject->id, 'title' => 'Yad görüş', 'starts_at' => $start->copy()->addDays(4)->setTime(10, 0)]);

        $query = ['start' => $start->toDateString(), 'end' => $start->copy()->endOfMonth()->toDateString()];

        $this->asStaff('designer');
        $titles = collect($this->getJson(route('calendar.events', $query))->assertOk()->json())->pluck('title')->implode('|');
        $this->assertStringContainsString('Öz görüş', $titles);
        $this->assertStringNotContainsString('Yad görüş', $titles);

        $this->asStaff('owner');
        $this->assertStringContainsString('Yad görüş', collect($this->getJson(route('calendar.events', $query))->json())->pluck('title')->implode('|'));
    }

    public function test_calendar_meeting_participants_and_project_are_validated_on_the_server(): void
    {
        $inactive = User::create([
            'name' => 'Keçmiş işçi', 'email' => 'old@qa3.test', 'password' => 'secret123',
            'role' => StaffRole::Designer->value, 'is_active' => false,
        ]);

        $this->asStaff('designer');
        $base = ['title' => 'Görüş', 'starts_at' => '2026-10-15 10:00:00', 'ends_at' => '2026-10-15 11:00:00'];

        Livewire::test(Calendar::class)
            ->mountAction('createMeeting')
            ->setActionData([...$base, 'project_id' => $this->world->project->id, 'participants' => [$inactive->id, 999999]])
            ->callMountedAction()
            ->assertHasActionErrors(['participants.0', 'participants.1']);

        // «Yalnız öz layihələri»: yad layihəyə görüş yaradıla bilməz.
        Livewire::test(Calendar::class)
            ->mountAction('createMeeting')
            ->setActionData([...$base, 'project_id' => $this->world->otherProject->id])
            ->callMountedAction()
            ->assertHasActionErrors(['project_id']);

        $this->assertSame(0, Meeting::count());

        Livewire::test(Calendar::class)
            ->mountAction('createMeeting')
            ->setActionData([...$base, 'project_id' => $this->world->project->id, 'participants' => [$this->world->user('owner')->id]])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $meeting = Meeting::sole();
        $this->assertSame([$this->world->user('owner')->id], array_map('intval', $meeting->participants));

        // Dizayner (Layihələr = Redaktə) görüşü silə bilmir — yalnız Tam.
        $this->assertFalse($this->world->user('designer')->can('delete', $meeting));
        $this->assertTrue($this->world->user('designer')->can('update', $meeting));
    }

    public function test_staff_of_a_non_member_project_cannot_download_its_procurement_file(): void
    {
        Notification::fake();
        Storage::disk('local')->put('procurement-files/yad.pdf', '%PDF-1.4 yad');
        $file = app(ProcurementFileService::class)->create($this->world->otherProject, ['title' => 'Yad', 'files' => ['procurement-files/yad.pdf']], $this->world->user('owner'));
        $url = route('procurement-files.download', [$file->current_version_id, 0]);

        $this->asStaff('procurement');
        $this->get($url)->assertForbidden();

        $this->asStaff('owner');
        $this->get($url)->assertOk();
    }

    /** rule-27 əvvəl BÜTÜN layihə menecerlərinə gedirdi — yad layihənin faktura nömrəsi də. */
    public function test_overdue_invoice_alert_reaches_only_managers_who_may_see_the_invoice(): void
    {
        Notification::fake();
        AutomationRule::create(['code' => 'rule-27', 'name' => 'Invoice overdue', 'trigger' => 't', 'priority' => 'critical', 'enabled' => true]);

        $outsiderManager = User::create([
            'name' => 'Başqa menecer', 'email' => 'pm2@qa3.test', 'password' => 'secret123',
            'role' => StaffRole::ProjectManager->value, 'is_active' => true,
        ]);

        Invoice::create([
            'project_id' => $this->world->project->id, 'client_id' => $this->world->client->id, 'number' => 'INV-QA3',
            'issue_date' => now()->subDays(20), 'due_date' => now()->subDays(5), 'status' => 'issued', 'total' => 100,
        ]);

        $this->artisan('automation:tick')->assertSuccessful();

        $isRule27 = fn (AutomationAlert $n) => $n->ruleCode === 'rule-27';
        Notification::assertSentTo($this->world->user('project_manager'), AutomationAlert::class, $isRule27);
        Notification::assertSentTo($this->world->user('owner'), AutomationAlert::class, $isRule27);
        Notification::assertNotSentTo($outsiderManager, AutomationAlert::class, $isRule27);
    }

    // ─────────────── Köməkçilər ───────────────

    private function asStaff(string $role): User
    {
        $user = $this->world->user($role)->fresh();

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
