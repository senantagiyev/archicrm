<?php

namespace Tests\Feature;

use App\Filament\Pages\FinanceOverview;
use App\Models\Expense;
use App\Models\User;
use App\Support\AccessMatrix;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Livewire\Features\SupportRedirects\SupportRedirects;
use Livewire\Livewire;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * «Maliyyə icmalı» səhifəsi — köhnə «Rentabellik»in yerinə. «Bu gün»
 * 2026-10-15 (Asia/Baku).
 */
class FinanceOverviewPageTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $studio;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-10-15 10:00:00', 'Asia/Baku'));
        Notification::fake();

        $this->studio = StudioWorld::make('finview');

        value(function (): void {
            $this->studio->project->update(['budget_plan' => 12000]);
            // StudioWorld: 500 ₼, plan tarixi 2026-10-22 — gözlənilir.
            $this->studio->project->payments()->create(['title' => 'Avans ödənişi', 'amount' => 3000, 'status' => 'paid', 'paid_at' => '2026-10-03 11:00:00', 'due_date' => '2026-10-01']);
            $this->studio->project->payments()->create(['title' => 'Sentyabr ödənişi', 'amount' => 1100, 'status' => 'paid', 'paid_at' => '2026-09-12 11:00:00', 'due_date' => '2026-09-10']);
            $this->studio->otherProject->payments()->create(['title' => 'Gecikən mərhələ', 'amount' => 750, 'due_date' => '2026-10-05']);
            $this->studio->otherProject->payments()->create(['title' => 'Uzaq ödəniş', 'amount' => 999, 'due_date' => '2026-12-20']);
            Expense::create(['category' => 'rent', 'amount' => 1200, 'date' => '2026-10-01', 'status' => 'paid']);
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        AccessMatrix::flushCache();

        parent::tearDown();
    }

    public function test_only_roles_with_full_studio_wide_payments_access_open_the_page(): void
    {
        foreach (['owner' => 200, 'accountant' => 200, 'project_manager' => 403, 'designer' => 403, 'visualizer' => 403, 'procurement' => 403] as $role => $expected) {
            $this->assertSame($expected, $this->statusFor($this->studio->user($role)), $role);
        }
    }

    public function test_the_old_profitability_page_is_gone(): void
    {
        $this->assertFalse(Route::has('filament.app.pages.profitability'));
        $this->assertTrue(Route::has('filament.app.pages.maliyye-icmali'));
    }

    public function test_tiles_show_the_month_figures_from_finance_summary(): void
    {
        $this->asStaff('accountant');

        Livewire::test(FinanceOverview::class)
            ->assertSet('month', '2026-10')
            ->assertSee('Oktyabr 2026')
            ->assertSee('3 000 ₼')   // daxil olan
            ->assertSee('500 ₼')     // gözlənilən (22.10)
            ->assertSee('750 ₼')     // gecikmiş
            ->assertSee('1 200 ₼')   // ofis xərci
            ->assertSee('1 800 ₼');  // xalis
    }

    public function test_month_can_be_switched_and_invalid_month_falls_back_to_current(): void
    {
        $this->asStaff('owner');

        Livewire::withQueryParams(['ay' => '2026-09'])
            ->test(FinanceOverview::class)
            ->assertSet('month', '2026-09')
            ->assertSee('Sentyabr 2026')
            ->call('nextMonth')
            ->assertSet('month', '2026-10')
            ->call('previousMonth')
            ->call('previousMonth')
            ->assertSet('month', '2026-08');

        Livewire::withQueryParams(['ay' => '2026-13'])
            ->test(FinanceOverview::class)
            ->assertSet('month', '2026-10');

        $september = app(FinanceOverview::class);
        $september->month = '2026-09';
        $this->assertSame(1100.0, $september->summary()['received']);
        $this->assertSame(0.0, $september->summary()['expected']);
        $this->assertSame(750.0, $september->summary()['overdue']);
    }

    public function test_overdue_and_upcoming_lists(): void
    {
        $this->asStaff('accountant');

        Livewire::test(FinanceOverview::class)
            ->assertSeeInOrder(['Gecikmiş ödənişlər', 'Gecikən mərhələ', '10 gün'])
            ->assertSeeInOrder(['Növbəti 30 gündə', 'Avans'])
            ->assertDontSee('Uzaq ödəniş'); // 20.12 — 30 gündən sonra
    }

    public function test_project_income_table_shows_income_only(): void
    {
        $this->asStaff('owner');

        $rows = collect(app(FinanceOverview::class)->projectIncome())->keyBy(fn ($row) => $row['project']->id);
        $main = $rows[$this->studio->project->id];

        $this->assertSame([12000.0, 4100.0, 7900.0, 500.0, 0.0], [$main['contract'], $main['received'], $main['balance'], $main['expected'], $main['overdue']]);
        $this->assertSame(750.0, $rows[$this->studio->otherProject->id]['overdue']);

        Livewire::test(FinanceOverview::class)
            ->assertSee('Layihələr üzrə gəlir')
            ->assertSee($this->studio->project->name)
            ->assertSee('12 000 ₼')
            ->assertDontSee('Marja');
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

    private function statusFor(User $user): int
    {
        $this->flushSession();
        AccessMatrix::flushCache();

        $status = $this->actingAs($user)->get(route('filament.app.pages.maliyye-icmali'))->getStatusCode();

        while (SupportRedirects::$redirectorCacheStack !== []) {
            app()->instance('redirect', array_pop(SupportRedirects::$redirectorCacheStack));
        }

        return $status;
    }
}
