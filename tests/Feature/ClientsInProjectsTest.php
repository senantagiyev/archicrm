<?php

namespace Tests\Feature;

use App\Enums\ClientStatus;
use App\Enums\LeadStatus;
use App\Filament\Resources\ClientResource;
use App\Filament\Resources\ClientResource\Pages\EditClient;
use App\Filament\Resources\ClientResource\Pages\ListClients;
use App\Filament\Resources\LeadResource;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Pages\CreateProject;
use App\Filament\Resources\ProjectResource\Pages\ProjectSettings;
use App\Models\Client;
use App\Models\ClientUser;
use App\Models\Lead;
use App\Models\Project;
use App\Models\User;
use App\Support\AccessMatrix;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * Müştərilər «Layihələr» modulunun içindədir (sahibkar, 2026-10-22 bənd 1):
 * layihə formasından yaratma/redaktə, layihələrin alt bəndi kimi siyahı,
 * silmə qaydası və lidin müştəriyə çevrilməsi.
 */
class ClientsInProjectsTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $studio;

    protected function setUp(): void
    {
        parent::setUp();

        AccessMatrix::flushCache();
        $this->studio = StudioWorld::make('alfa');
    }

    public function test_a_client_is_created_inline_from_the_project_form_and_becomes_a_client_with_the_first_project(): void
    {
        $owner = $this->asStaff('owner');

        $component = Livewire::test(CreateProject::class)
            ->callFormComponentAction('client_id', 'createOption', data: [
                'name' => 'Leyla Məmmədova',
                'company' => 'Villa MMC',
                'status' => ClientStatus::Lead->value,
                'email' => 'leyla@villa.test',
                'phone' => '+994501112233',
                'portal_password' => 'portal-sifre-1',
            ])
            ->assertHasNoFormComponentActionErrors();

        $client = Client::where('name', 'Leyla Məmmədova')->firstOrFail();

        $this->assertSame('Villa MMC', $client->company);
        $this->assertSame(ClientStatus::Lead, $client->status);
        $component->assertSchemaStateSet(['client_id' => $client->id]);

        // Portal şifrəsi inline pəncərədən də portal hesabına çevrilir.
        $portal = ClientUser::where('client_id', $client->id)->where('email', 'leyla@villa.test')->first();
        $this->assertNotNull($portal, 'Portal hesabı yaradılmadı.');
        $this->assertNotEmpty($portal->password);

        $component
            ->fillForm([
                'name' => 'Villa layihəsi',
                'type' => 'house',
                'status' => 'active',
                'client_response_days' => 3,
                'manager_user_id' => $owner->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $project = Project::where('name', 'Villa layihəsi')->firstOrFail();
        $this->assertSame($client->id, $project->client_id);
        // TZ §5.12: ilk layihə ilə lid müştəriyə çevrilir.
        $this->assertSame(ClientStatus::Client, $client->fresh()->status);
    }

    public function test_inline_client_form_validates_like_the_client_resource(): void
    {
        $this->asStaff('owner');

        Livewire::test(CreateProject::class)
            ->callFormComponentAction('client_id', 'createOption', data: [
                'name' => '',
                'status' => ClientStatus::Lead->value,
                'portal_password' => 'portal-sifre-1',
            ])
            ->assertHasFormComponentActionErrors(['name', 'portal_password']);

        $this->assertSame(2, Client::count(), 'Yarımçıq müştəri yaranmamalıdır.');
    }

    public function test_the_selected_client_is_edited_inline_from_project_settings(): void
    {
        $this->asStaff('owner');

        Livewire::test(ProjectSettings::class, ['record' => $this->studio->project->getRouteKey()])
            ->assertFormComponentActionVisible('client_id', 'editOption')
            ->callFormComponentAction('client_id', 'editOption', data: [
                'name' => 'Alfa müştəri (yeni ad)',
                'phone' => '+994551234567',
            ])
            ->assertHasNoFormComponentActionErrors();

        $client = $this->studio->client->fresh();
        $this->assertSame('Alfa müştəri (yeni ad)', $client->name);
        $this->assertSame('+994551234567', $client->phone);
    }

    public function test_inline_client_buttons_follow_the_client_policy(): void
    {
        // Dizayner layihəni redaktə edə bilir, müştəriləri isə yalnız görür.
        $this->asStaff('designer');

        Livewire::test(ProjectSettings::class, ['record' => $this->studio->project->getRouteKey()])
            ->assertFormComponentActionHidden('client_id', 'createOption')
            ->assertFormComponentActionHidden('client_id', 'editOption');
    }

    public function test_a_client_with_live_projects_is_not_deleted_and_a_clear_message_is_shown(): void
    {
        $this->asStaff('owner');

        Livewire::test(EditClient::class, ['record' => $this->studio->client->getRouteKey()])
            ->callAction(DeleteAction::class)
            ->assertNotified('Müştəri silinmədi');

        $this->assertNotSoftDeleted($this->studio->client);
    }

    public function test_a_client_without_live_projects_is_deleted_from_the_list(): void
    {
        $this->asStaff('owner');

        $client = $this->inStudio(fn () => Client::create(['name' => 'Layihəsiz müştəri', 'status' => 'lead']));

        Livewire::test(ListClients::class)
            ->callAction(TestAction::make('delete')->table($client));

        $this->assertSoftDeleted($client);
    }

    public function test_only_full_client_access_may_delete(): void
    {
        // Layihə meneceri: Müştərilər = Redaktə — silmə düyməsi yoxdur.
        $this->asStaff('project_manager');

        Livewire::test(ListClients::class)
            ->assertActionHidden(TestAction::make('delete')->table($this->studio->secondClient));
    }

    public function test_clients_are_a_sub_item_of_projects_and_not_a_top_level_crm_entry(): void
    {
        $this->asStaff('owner');

        $groups = collect(Filament::getNavigation());

        $topLevel = $groups->flatMap(fn (NavigationGroup $group) => collect($group->getItems())
            ->map(fn (NavigationItem $item) => $item->getLabel()));
        $this->assertNotContains('Müştərilər', $topLevel->all(), 'Müştərilər menyunun yuxarı səviyyəsində qalmamalıdır.');

        $projectsGroup = $groups->first(fn (NavigationGroup $group) => $group->getLabel() === 'Layihələr');
        $projectsItem = collect($projectsGroup->getItems())->first(fn (NavigationItem $item) => $item->getLabel() === 'Layihələr');
        $children = collect($projectsItem->getChildItems())->map(fn (NavigationItem $item) => $item->getLabel());

        $this->assertContains('Müştərilər', $children->all());

        // Siyahı və köhnə marşrutlar işləyir.
        $this->get(ClientResource::getUrl('index'))->assertOk()->assertSee($this->studio->client->name);
        $this->get(ClientResource::getUrl('edit', ['record' => $this->studio->client]))->assertOk();
        $this->get(ProjectResource::getUrl('index'))->assertOk()->assertSee(ClientResource::getUrl('index'), false);
    }

    public function test_navigation_groups_start_with_projects_and_end_with_system(): void
    {
        $this->asStaff('owner');

        $labels = collect(Filament::getNavigation())
            ->map(fn (NavigationGroup $group) => $group->getLabel())
            ->values();

        // Qrupsuz «İcmal» ən yuxarıda, sonra «Layihələr».
        $this->assertNull($labels->first());
        $this->assertSame('Layihələr', $labels->get(1));
        $this->assertSame('Sistem', $labels->last());
        $this->assertGreaterThan($labels->search('Layihələr'), $labels->search('Maliyyə'));
    }

    public function test_a_lead_is_still_converted_to_a_client(): void
    {
        $this->asStaff('owner');

        $lead = $this->inStudio(fn () => Lead::create([
            'first_name' => 'Nigar', 'last_name' => 'Əliyeva', 'phone' => '+994501234567',
            'status' => LeadStatus::Negotiation->value,
        ]));

        $client = LeadResource::convertToClient($lead);

        $this->assertTrue($client->wasRecentlyCreated);
        $this->assertSame(ClientStatus::Client, $client->status);
        $this->assertSame(LeadStatus::Won, $lead->fresh()->status);
        $this->assertContains($client->id, ClientResource::getEloquentQuery()->pluck('id')->all());
    }

    // ── Köməkçilər ───────────────────────────────────────────────────────────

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
}
