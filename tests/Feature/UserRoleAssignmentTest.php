<?php

namespace Tests\Feature;

use App\Enums\AccessLevel;
use App\Enums\Domain;
use App\Enums\StaffRole;
use App\Filament\Resources\RoleResource\Pages\EditRole;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Role;
use App\Models\User;
use App\Support\AccessMatrix;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * Sahibkar (2026-10-22, bənd 5): Komanda formasında TƏK «Rol» seçimi — istənilən
 * rol (əsas və ya sonradan yaradılmış) eyni qaydada verilir. `role_id` həmişə
 * yazılır, `users.role` (kodun bildiriş/sahibkar yoxlamaları üçün baza rolu)
 * seçilmiş roldan çıxarılır.
 */
class UserRoleAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $alpha;

    private StudioWorld $beta;

    protected function setUp(): void
    {
        parent::setUp();

        AccessMatrix::flushCache();
        $this->alpha = StudioWorld::make('alpha');
        $this->beta = StudioWorld::make('beta');
    }

    protected function tearDown(): void
    {
        AccessMatrix::flushCache();

        parent::tearDown();
    }

    public function test_the_team_form_has_one_role_select_listing_the_role_catalogue(): void
    {
        $owner = $this->asOwner($this->alpha);
        $custom = $this->customRole($this->alpha, 'Smetaçı', [Domain::Budget->value => 3]);
        $inactive = $this->customRole($this->alpha, 'Köhnə rol', [], active: false);

        Livewire::actingAs($owner)->test(CreateUser::class)
            ->assertFormFieldExists('role_id')
            ->assertFormFieldDoesNotExist('role')
            ->assertSee('Smetaçı');

        $options = UserResource::roleOptions(null);

        $this->assertArrayHasKey($custom->id, $options);
        $this->assertArrayHasKey($this->platformRole('designer')->id, $options);
        $this->assertArrayNotHasKey($inactive->id, $options, 'Deaktiv rol təklif olunur.');
        $this->assertSame(['Smetaçı'], array_values(array_intersect($options, ['Smetaçı'])));
    }

    public function test_assigning_a_created_role_stores_it_and_derives_the_base_role(): void
    {
        $owner = $this->asOwner($this->alpha);
        $custom = $this->customRole($this->alpha, 'Smetaçı', [Domain::Budget->value => 3, Domain::Projects->value => 1]);

        $this->createUser($owner, 'smetaci@alpha.test', $custom->id)->assertHasNoFormErrors();

        $user = User::where('email', 'smetaci@alpha.test')->sole();
        $this->assertSame($custom->id, $user->role_id);
        $this->assertSame(StaffRole::Visualizer, $user->role, 'Heç bir «Tam» idarəetmə domeni yoxdur → ən az imtiyazlı baza.');
        $this->assertSame(AccessLevel::Full, AccessMatrix::level($user, Domain::Budget));
        $this->assertSame('Smetaçı', $user->roleName());
    }

    public function test_assigning_a_built_in_role_keeps_its_key_as_base_role(): void
    {
        $owner = $this->asOwner($this->alpha);
        $accountant = $this->platformRole('accountant');

        $this->createUser($owner, 'muhasib@alpha.test', $accountant->id)->assertHasNoFormErrors();

        $user = User::where('email', 'muhasib@alpha.test')->sole();
        $this->assertSame($accountant->id, $user->role_id);
        $this->assertSame(StaffRole::Accountant, $user->role);
        $this->assertSame(AccessLevel::Full, AccessMatrix::level($user, Domain::Payments));
    }

    public function test_a_governing_created_role_derives_the_owner_base_role(): void
    {
        $owner = $this->asOwner($this->alpha);
        $director = $this->customRole($this->alpha, 'Direktor', [Domain::OwnerDashboard->value => 3, Domain::Payments->value => 3]);

        $this->createUser($owner, 'direktor@alpha.test', $director->id)->assertHasNoFormErrors();

        $this->assertSame(StaffRole::Owner, User::where('email', 'direktor@alpha.test')->sole()->role);
    }

    /** Saxta Livewire state ilə mövcud olmayan rol yazılmır. */
    public function test_a_nonexistent_role_cannot_be_assigned_through_the_form(): void
    {
        $owner = $this->asOwner($this->alpha);

        $this->createUser($owner, 'yad@alpha.test', 999999)->assertHasFormErrors(['role_id']);

        $this->assertNull(User::withoutGlobalScopes()->where('email', 'yad@alpha.test')->first());
    }

    /** Kodla (yalnız enum ilə) yaradılmış işçinin kartı rolunu düzgün göstərir. */
    public function test_editing_a_legacy_enum_only_user_shows_and_keeps_its_role(): void
    {
        $owner = $this->asOwner($this->alpha);
        $designer = $this->alpha->user('designer');
        DB::table('users')->where('id', $designer->id)->update(['role_id' => null]);

        Livewire::actingAs($owner)
            ->test(EditUser::class, ['record' => $designer->getKey()])
            ->assertSchemaStateSet(['role_id' => $this->platformRole('designer')->id])
            ->call('save')
            ->assertHasNoFormErrors();

        $designer->refresh();
        $this->assertSame($this->platformRole('designer')->id, $designer->role_id);
        $this->assertSame(StaffRole::Designer, $designer->role);
    }

    public function test_the_team_list_shows_and_filters_by_the_role_name(): void
    {
        $owner = $this->asOwner($this->alpha);
        $custom = $this->customRole($this->alpha, 'Smetaçı', [Domain::Budget->value => 3]);
        $this->alpha->user('visualizer')->forceFill(['role_id' => $custom->id])->save();

        Livewire::actingAs($owner)
            ->test(ListUsers::class)
            ->assertSee('Smetaçı')
            ->filterTable('role_id', $custom->id)
            ->assertCanSeeTableRecords([$this->alpha->user('visualizer')])
            ->assertCanNotSeeTableRecords([$this->alpha->user('designer')])
            ->filterTable('role_id', $this->platformRole('designer')->id)
            ->assertCanSeeTableRecords([$this->alpha->user('designer')]);
    }

    /** Əsas rol yerində redaktə olunur — bir rol, bir sətir; daşıyıcılar dərhal yeni hüququ alır. */
    public function test_editing_a_built_in_role_edits_it_in_place_for_every_holder(): void
    {
        $owner = $this->asOwner($this->alpha);
        $platformDesigner = $this->platformRole('designer');
        $designer = $this->alpha->user('designer');
        $designer->forceFill(['role_id' => $platformDesigner->id])->save();
        $betaDesigner = $this->beta->user('designer');
        $betaDesigner->forceFill(['role_id' => $platformDesigner->id])->saveQuietly();

        Livewire::actingAs($owner)
            ->test(EditRole::class, ['record' => $platformDesigner->getKey()])
            ->fillForm(['levels.payments' => 1])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(1, Role::query()->where('key', 'designer')->count(), 'Redaktə nüsxə yaratmamalıdır.');
        $this->assertSame($platformDesigner->id, $designer->fresh()->role_id);
        $this->assertSame($platformDesigner->id, User::withoutGlobalScopes()->find($betaDesigner->id)->role_id);
        AccessMatrix::flushCache();
        $this->assertSame(AccessLevel::View, AccessMatrix::level($designer->fresh(), Domain::Payments));
        $this->assertSame(AccessLevel::View, AccessMatrix::level(User::withoutGlobalScopes()->find($betaDesigner->id), Domain::Payments));
    }

    /** Rolun icazələri dəyişəndə daşıyıcıların baza rolu da yenilənir. */
    public function test_changing_a_created_roles_levels_rederives_its_holders_base_role(): void
    {
        $owner = $this->asOwner($this->alpha);
        $custom = $this->customRole($this->alpha, 'Smetaçı', [Domain::Budget->value => 3]);
        $this->createUser($owner, 'smetaci@alpha.test', $custom->id);

        Livewire::actingAs($owner)
            ->test(EditRole::class, ['record' => $custom->getKey()])
            ->fillForm(['levels.payments' => 3])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(StaffRole::Accountant, User::where('email', 'smetaci@alpha.test')->sole()->role);
    }

    /**
     * Köçürmə: role_id-siz işçiyə açar üzrə rol sətri yazılır, giriş hüququ
     * dəyişmir, təkrar işlədilsə heç nə dəyişmir (studiyalar silindikdən sonra da).
     */
    public function test_the_migration_assigns_the_currently_resolved_role_row(): void
    {
        DB::table('users')->update(['role_id' => null]);
        $alphaDesigner = $this->alpha->user('designer');
        $before = AccessMatrix::level($alphaDesigner->fresh(), Domain::Payments);
        AccessMatrix::flushCache();

        $migration = require database_path('migrations/2026_10_22_400000_assign_role_rows_to_every_user.php');
        $migration->up();
        $migration->up();

        $this->assertSame($this->platformRole('designer')->id, $alphaDesigner->fresh()->role_id);
        $this->assertSame($this->platformRole('designer')->id, User::withoutGlobalScopes()->find($this->beta->user('designer')->id)->role_id);
        $this->assertSame($this->platformRole('owner')->id, $this->alpha->user('owner')->fresh()->role_id);
        $this->assertSame(1, Role::query()->where('key', 'designer')->count(), 'Əsas rol sətri təkrarlandı.');

        AccessMatrix::flushCache();
        $this->assertSame($before, AccessMatrix::level($alphaDesigner->fresh(), Domain::Payments));
    }

    private function createUser(User $owner, string $email, int $roleId): Testable
    {
        return Livewire::actingAs($owner)
            ->test(CreateUser::class)
            ->fillForm([
                'name' => 'Yeni işçi',
                'email' => $email,
                'role_id' => $roleId,
                'password' => 'secret123',
                'is_active' => true,
            ])
            ->call('create');
    }

    /** @param  array<string, int>  $levels */
    private function customRole(StudioWorld $studio, string $name, array $levels, bool $active = true): Role
    {
        return Role::create([
            'key' => Role::generateKey($name),
            'name' => $name,
            'levels' => array_merge(array_fill_keys(array_map(fn (Domain $d) => $d->value, Domain::cases()), 0), $levels),
            'own_projects_only' => false,
            'is_system' => false,
            'active' => $active,
        ]);
    }

    private function platformRole(string $key): Role
    {
        return Role::query()->where('key', $key)->sole();
    }

    private function asOwner(StudioWorld $studio): User
    {
        $owner = $studio->user('owner');

        AccessMatrix::flushCache();
        $this->actingAs($owner);
        Filament::setCurrentPanel('app');

        return $owner;
    }
}
