<?php

namespace Tests\Feature;

use App\Enums\ExpenseCategory;
use App\Enums\ExpenseStatus;
use App\Filament\Resources\ExpenseResource\Pages\CreateExpense;
use App\Filament\Resources\ExpenseResource\Pages\ListExpenses;
use App\Models\Expense;
use App\Models\User;
use App\Services\Finance\FinanceSummary;
use App\Support\AccessMatrix;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportRedirects\SupportRedirects;
use Livewire\Livewire;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * Xərclər = ofis xərcləri (sahibkarın 13-cü bəndi): layihəyə bağlı deyil,
 * mühasibatlıq domenidir, «yalnız öz layihələri» rolları görmür.
 */
class OfficeExpensesTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $studio;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-10-15 10:00:00', 'Asia/Baku'));
        Notification::fake();

        $this->studio = StudioWorld::make('office');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        AccessMatrix::flushCache();

        parent::tearDown();
    }

    public function test_expense_form_has_no_project_and_records_the_creator(): void
    {
        $accountant = $this->asStaff('accountant');

        Livewire::test(CreateExpense::class)
            ->assertSchemaComponentDoesNotExist('project_id')
            ->fillForm([
                'category' => ExpenseCategory::Rent->value,
                'vendor' => 'Ofis icarəsi MMC',
                'date' => '2026-10-01',
                'amount' => 1500,
                'status' => ExpenseStatus::Pending->value,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $expense = Expense::query()->sole();
        $this->assertNull($expense->project_id);
        $this->assertSame($accountant->id, $expense->created_by_user_id);
        $this->assertSame(ExpenseCategory::Rent, $expense->category);
    }

    public function test_project_id_is_no_longer_mass_assignable(): void
    {
        $expense = value(fn () => Expense::create([
            'project_id' => $this->studio->project->id,
            'category' => 'software',
            'amount' => 49,
            'date' => '2026-10-02',
            'status' => 'approved',
        ]));

        $this->assertNull($expense->fresh()->project_id);
    }

    public function test_only_studio_wide_payments_roles_see_and_manage_office_expenses(): void
    {
        $expense = value(fn () => Expense::create([
            'category' => 'utilities', 'amount' => 80, 'date' => '2026-10-02', 'status' => 'pending',
        ]));

        $expectations = [
            //                view   create  update  delete
            'owner' => [true, true, true, true],
            'accountant' => [true, true, true, true],
            'project_manager' => [false, false, false, false], // Ödənişlər = Baxış, amma yalnız öz layihələri
            'designer' => [false, false, false, false],
            'visualizer' => [false, false, false, false],
            'procurement' => [false, false, false, false],
        ];

        foreach ($expectations as $role => [$view, $create, $update, $delete]) {
            $user = $this->studio->user($role);
            AccessMatrix::flushCache();

            $this->assertSame($view, $user->can('viewAny', Expense::class), "{$role} viewAny");
            $this->assertSame($view, $user->can('view', $expense), "{$role} view");
            $this->assertSame($create, $user->can('create', Expense::class), "{$role} create");
            $this->assertSame($update, $user->can('update', $expense), "{$role} update");
            $this->assertSame($delete, $user->can('delete', $expense), "{$role} delete");
        }
    }

    public function test_legacy_project_linked_expense_is_still_an_office_expense(): void
    {
        $expense = value(fn () => Expense::create([
            'category' => 'material', 'amount' => 300, 'date' => '2026-10-03', 'status' => 'approved',
        ]));
        // Köhnə sətir: sütun saxlanılıb, dəyəri silinmir.
        DB::table('expenses')->where('id', $expense->id)->update(['project_id' => $this->studio->otherProject->id]);

        $this->asStaff('accountant');

        Livewire::test(ListExpenses::class)->assertCanSeeTableRecords([$expense]);
        $this->assertSame(300.0, app(FinanceSummary::class)->forMonth(CarbonImmutable::create(2026, 10, 1))['expenses']);
    }

    public function test_period_filter_limits_the_list_by_date(): void
    {
        [$september, $october] = value(fn () => [
            Expense::create(['category' => 'rent', 'amount' => 1000, 'date' => '2026-09-30', 'status' => 'paid']),
            Expense::create(['category' => 'rent', 'amount' => 1000, 'date' => '2026-10-01', 'status' => 'paid']),
        ]);

        $this->asStaff('owner');

        Livewire::test(ListExpenses::class)
            ->filterTable('period', ['from' => '2026-10-01', 'until' => '2026-10-31'])
            ->assertCanSeeTableRecords([$october])
            ->assertCanNotSeeTableRecords([$september]);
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
}
