<?php

namespace Tests\Feature\Scenarios;

use App\Enums\AccessLevel;
use App\Enums\Domain;
use App\Filament\Resources\RoleResource\Pages\CreateRole;
use App\Models\Role;
use App\Models\User;
use App\Support\AccessMatrix;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * Scenario: the screens that decide who can do what — Komanda and Rollar. A
 * defect here is a permission defect in every other module.
 */
class AdminModuleScenarioTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $alfa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->alfa = StudioWorld::make('alfa');
    }

    // ---------------------------------------------------------------- Komanda

    /**
     * Cost rates are what the profitability report is built on and what people
     * are most sensitive about. A designer must not read colleagues' rates.
     */
    public function test_cost_rates_are_not_readable_by_roles_without_analytics(): void
    {
        $this->alfa->user('designer')->forceFill(['hourly_internal_cost' => 37.5])->save();

        $status = $this->actingAs($this->alfa->user('designer'))
            ->get(route('filament.app.resources.users.index'))
            ->status();

        $this->assertContains($status, [403, 404], 'Dizayner komanda siyahısına (və saatlıq tariflərə) girdi.');
    }

    public function test_a_deactivated_employee_keeps_no_panel_access(): void
    {
        $designer = $this->alfa->user('designer');
        $designer->forceFill(['is_active' => false])->save();

        $status = $this->actingAs($designer->fresh())
            ->get(route('filament.app.pages.dashboard'))
            ->status();

        $this->assertNotSame(200, $status, 'Deaktiv işçi panelə girə bildi.');
    }

    // -------------------------------------------------------------- Studiyalar

    public function test_an_active_studios_portal_still_works(): void
    {
        $status = $this->actingAs($this->alfa->portalUser, 'customer')
            ->get(route('portal.projects.show', $this->alfa->project->id))
            ->status();

        $this->assertSame(200, $status, 'Aktiv studiyanın müştərisi portala girə bilmir.');
    }

    // ------------------------------------------------------------------ Rollar

    /** One role, one row: editing a built-in role applies to every holder at once. */
    public function test_editing_a_built_in_role_applies_to_its_holders(): void
    {
        $designerA = $this->alfa->user('designer');

        $this->assertFalse(
            AccessMatrix::allows($designerA, Domain::Payments, AccessLevel::View),
            'İlkin şərt: dizaynerə ödənişlər qapalıdır.',
        );

        $system = Role::query()->where('key', 'designer')->firstOrFail();
        $system->update(['levels' => [Domain::Payments->value => AccessLevel::Full->value] + $system->levels]);
        AccessMatrix::flushCache();

        $this->assertTrue(
            AccessMatrix::allows($designerA->fresh(), Domain::Payments, AccessLevel::Full),
            'Rolun dəyişikliyi daşıyıcıya tətbiq olunmadı.',
        );
        $this->assertSame(1, Role::query()->where('key', 'designer')->count(), 'Redaktə nüsxə yaratdı.');
    }

    /**
     * Deactivation has to REVOKE. Resolution used to filter `active` inside the
     * lookup and then fall through to the platform default, so switching a role
     * off quietly meant "revert to default" and the user kept working.
     */
    public function test_deactivating_a_role_revokes_the_access_it_granted(): void
    {
        $designer = $this->alfa->user('designer');

        $this->assertTrue(
            AccessMatrix::allows($designer, Domain::Brief, AccessLevel::View),
            'İlkin şərt: dizayner brifi görür.',
        );

        Role::query()->where('key', 'designer')->firstOrFail()->update(['active' => false]);
        AccessMatrix::flushCache();

        $this->assertFalse(
            AccessMatrix::allows($designer->fresh(), Domain::Brief, AccessLevel::View),
            'Rol deaktiv edildi, amma istifadəçi platforma defoltuna qayıdıb işləməyə davam edir.',
        );
    }

    public function test_a_custom_role_created_in_the_panel_is_a_plain_deletable_role(): void
    {
        $this->actingAs($this->alfa->user('owner'));

        $page = new CreateRole;
        $data = (fn () => $this->mutateFormDataBeforeCreate([
            'key' => 'alfa-reviewer',
            'name' => 'Alfa reviewer',
            'levels' => [Domain::Payments->value => AccessLevel::Full->value],
            'own_projects_only' => false,
            'active' => true,
        ]))->call($page);

        $role = Role::create($data);

        $this->assertSame('alfa_reviewer', $role->key, 'Açar addan yaranmalıdır.');
        $this->assertNull($role->deletionBlocker());
        $this->assertFalse($role->is_system, 'Xüsusi rol sistem rolu kimi işarələndi — silinə bilməz.');
    }

    public function test_the_last_active_owner_cannot_be_locked_out(): void
    {
        $owner = $this->alfa->user('owner');

        $this->assertTrue($owner->isLastActiveOwner(), 'İlkin şərt: studiyanın tək sahibkarı.');

        try {
            $owner->update(['is_active' => false]);

            $this->fail('Studiyanın son sahibkarı deaktiv edildi — heç kim Komanda və Rollara girə bilməz.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('son aktiv sahibkar', $e->getMessage());
        }

        $this->assertTrue($owner->fresh()->is_active);
    }

    public function test_an_owner_can_be_deactivated_when_another_owner_remains(): void
    {
        value(fn () => User::create([
            'name' => 'İkinci sahibkar',
            'email' => 'owner2@alfa.test',
            'password' => 'secret123',
            'role' => 'owner',
            'is_active' => true,
        ]));

        $this->alfa->user('owner')->update(['is_active' => false]);

        $this->assertFalse($this->alfa->user('owner')->fresh()->is_active);
    }

    public function test_a_deactivated_role_grants_nothing(): void
    {
        $analyst = Role::create([
            'key' => 'analitik',
            'name' => 'Analitik',
            'levels' => [Domain::Payments->value => AccessLevel::Full->value],
            'own_projects_only' => false,
            'is_system' => false,
            'active' => false,
        ]);

        $user = $this->alfa->user('visualizer');
        $user->forceFill(['role_id' => $analyst->id])->save();
        AccessMatrix::flushCache();

        $this->assertFalse(
            AccessMatrix::allows($user->fresh(), Domain::Payments, AccessLevel::Full),
            'Deaktiv edilmiş rol hələ də hüquq verir.',
        );
    }

    public function test_the_role_seeder_stays_idempotent(): void
    {
        $before = Role::withoutGlobalScopes()->count();

        $this->seed(RoleSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->assertSame(
            $before,
            Role::withoutGlobalScopes()->count(),
            'RoleSeeder təkrar işlədikdə rolları dublikat edir.',
        );
    }

    /**
     * The role constructor has to be able to govern access to itself. Keying the
     * governance screens off the raw `role` column meant a custom role could
     * neither grant nor revoke Komanda and Rollar — the feature looked present
     * and did nothing on the three screens that matter most.
     */
    public function test_a_custom_role_can_be_granted_team_and_role_administration(): void
    {
        $delegate = Role::create([
            'key' => 'studio-admin',
            'name' => 'Studiya administratoru',
            'levels' => [Domain::OwnerDashboard->value => AccessLevel::Full->value],
            'own_projects_only' => false,
            'is_system' => false,
            'active' => true,
        ]);

        $user = $this->alfa->user('project_manager');
        $user->forceFill(['role_id' => $delegate->id])->save();
        AccessMatrix::flushCache();

        $this->assertTrue(
            $user->fresh()->can('viewAny', User::class),
            'Rəhbər paneli = Tam verilmiş xüsusi rol Komandaya girə bilmir.',
        );
    }

    public function test_a_custom_role_can_also_have_team_administration_taken_away(): void
    {
        $stripped = Role::create([
            'key' => 'sahibkar-mehdud',
            'name' => 'Məhdud sahibkar',
            'levels' => [Domain::Projects->value => AccessLevel::Full->value],
            'own_projects_only' => false,
            'is_system' => false,
            'active' => true,
        ]);

        $owner = $this->alfa->user('owner');
        $owner->forceFill(['role_id' => $stripped->id])->save();
        AccessMatrix::flushCache();

        $this->assertFalse(
            $owner->fresh()->can('viewAny', User::class),
            'Rəhbər paneli verilməmiş xüsusi rol hələ də Komandanı idarə edir — matris nəzərə alınmır.',
        );
    }

    /** Former platform admins are plain owners now — no studio is needed to work. */
    public function test_an_owner_created_outside_the_panel_reaches_the_dashboard(): void
    {
        $admin = User::create([
            'name' => 'Keçmiş platforma admini',
            'email' => 'platform@archi.test',
            'password' => 'secret123',
            'role' => 'owner',
            'is_active' => true,
        ]);

        $status = $this->actingAs($admin)->get(route('filament.app.pages.dashboard'))->status();

        $this->assertSame(200, $status, 'Sahibkar paneldən kənarda qaldı.');
    }
}
