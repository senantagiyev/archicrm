<?php

namespace Tests\Feature;

use App\Enums\Domain;
use App\Filament\Resources\RoleResource\Pages\CreateRole;
use App\Filament\Resources\RoleResource\Pages\EditRole;
use App\Filament\Resources\RoleResource\Pages\ListRoles;
use App\Models\Role;
use App\Models\User;
use App\Support\AccessMatrix;
use Database\Seeders\RoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * Müştəri şikayəti (2026-10-15): «Rollar»da mövcud rolu redaktə edib yadda
 * saxlayanda redaktə yerinə YENİ rol yaranır, bəzən isə «açar artıq istifadə
 * olunub» xətası çıxır.
 *
 * Studiyalar silindikdən sonra (2026-10-22) hər rol bir sətirdir və yerində
 * redaktə olunur — surət (copy-on-write) yoxdur, `roles.key` unikaldır.
 */
class RoleEditInPlaceTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $alpha;

    private Role $designer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        AccessMatrix::flushCache();
        $this->alpha = StudioWorld::make('alpha');
        $this->designer = Role::query()->where('key', 'designer')->sole();
    }

    protected function tearDown(): void
    {
        AccessMatrix::flushCache();

        parent::tearDown();
    }

    public function test_editing_a_standard_role_twice_keeps_one_row(): void
    {
        $owner = $this->asOwner($this->alpha);

        Livewire::actingAs($owner)
            ->test(EditRole::class, ['record' => $this->designer->getKey()])
            ->fillForm(['name' => 'Memar', 'levels.payments' => 1])
            ->call('save')
            ->assertHasNoFormErrors();

        $copy = Role::query()->where('key', 'designer')->sole();
        $this->assertSame($this->designer->id, $copy->id, 'Rol yerində redaktə olunmalıdır — nüsxə yox.');
        $this->assertSame('Memar', $copy->name);

        Livewire::actingAs($owner)
            ->test(ListRoles::class)
            ->assertCanSeeTableRecords([$copy])
            // Sahibkar (2026-10-22): «xüsusi / sistem rolu» fərqi UI-da yoxdur.
            ->assertDontSee('standart rol, studiyanızda dəyişdirilib')
            ->assertDontSee('Standarta qaytar');

        // İkinci redaktə həmin sətri yeniləyir, yeni sətir yaratmır.
        Livewire::actingAs($owner)
            ->test(EditRole::class, ['record' => $copy->getKey()])
            ->fillForm(['name' => 'Baş memar'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(1, Role::query()->where('key', 'designer')->count());
        $this->assertSame('Baş memar', $copy->fresh()->name);
        $this->assertSame(1, AccessMatrix::level($this->alpha->user('designer'), Domain::Payments)->value);
    }

    /**
     * Əsas rolun «Sil» düyməsi GİZLƏNMİR — modal səbəbi yazır, rol silinmir.
     * Əvvəl düymə səssizcə yox olurdu.
     */
    public function test_a_built_in_role_explains_why_it_cannot_be_deleted(): void
    {
        $owner = $this->asOwner($this->alpha);

        Livewire::actingAs($owner)
            ->test(EditRole::class, ['record' => $this->designer->getKey()])
            ->fillForm(['name' => 'Memar'])
            ->call('save');
        $copy = Role::query()->where('key', 'designer')->sole();

        Livewire::actingAs($owner)
            ->test(ListRoles::class)
            ->assertTableActionVisible('delete', $copy)
            ->mountTableAction('delete', $copy)
            ->call('callMountedAction')
            ->assertNotified('Rol silinmədi');

        $this->assertModelExists($copy);
    }

    /** Sonradan yaradılmış, heç kimə verilməmiş rol silinir. */
    public function test_an_unassigned_role_can_be_deleted(): void
    {
        $owner = $this->asOwner($this->alpha);

        Livewire::actingAs($owner)
            ->test(CreateRole::class)
            ->fillForm(['name' => 'Müvəqqəti rol'])
            ->call('create')
            ->assertHasNoFormErrors();
        $role = Role::query()->where('name', 'Müvəqqəti rol')->sole();

        Livewire::actingAs($owner)
            ->test(ListRoles::class)
            ->callTableAction('delete', $role);

        $this->assertModelMissing($role);
    }

    /**
     * Açar formada yoxdur: addan yaranır və əsas rolun açarını HEÇ VAXT
     * tutmur — tutsa, həmin əsas rolu bütün daşıyıcıları üçün əvəzləyərdi.
     */
    public function test_a_new_role_gets_a_generated_key_that_never_shadows_a_built_in_role(): void
    {
        $owner = $this->asOwner($this->alpha);

        Livewire::actingAs($owner)
            ->test(CreateRole::class)
            ->fillForm(['name' => 'Designer'])
            ->call('create')
            ->assertHasNoFormErrors();

        $role = Role::query()->where('name', 'Designer')->sole();
        $this->assertNotSame('designer', $role->key);
        $this->assertFalse($role->isBuiltIn());
    }

    /** Komanda formasında rol adla seçilir — eyni adlı ikinci rol yaradılmır. */
    public function test_a_role_name_must_be_unique(): void
    {
        $owner = $this->asOwner($this->alpha);

        Livewire::actingAs($owner)
            ->test(CreateRole::class)
            ->fillForm(['name' => 'Baş dizayner / Memar'])
            ->call('create')
            ->assertHasFormErrors(['name']);

        $this->assertSame(1, Role::query()->where('name', 'Baş dizayner / Memar')->count());
    }

    /** Rol formasında «Açar» sahəsi və «Sistem» sütunu yoxdur. */
    public function test_the_role_ui_has_no_system_or_key_distinction(): void
    {
        $owner = $this->asOwner($this->alpha);

        Livewire::actingAs($owner)
            ->test(ListRoles::class)
            ->assertTableColumnDoesNotExist('is_system')
            ->assertDontSee('Xüsusi rol');

        Livewire::actingAs($owner)
            ->test(EditRole::class, ['record' => $this->designer->getKey()])
            ->assertFormFieldDoesNotExist('key');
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
