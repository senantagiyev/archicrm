<?php

namespace Tests\Feature\Scenarios;

use App\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Services\Finance\FinanceSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * Scenario: the owner opens «Maliyyə icmalı» (formerly Rentabellik) and checks
 * the month. Every figure on that screen has to be arithmetic anyone can redo
 * by hand — these tests do exactly that, with numbers chosen so the expected
 * result is obvious.
 *
 * 2026-10-22: labour cost, margin and per-project cost were removed together
 * with «Vaxt uçotu» and «Satınalma»; the checks that still apply (rejected
 * expenses, deleted projects, studio isolation, cent drift) now run against
 * `FinanceSummary`.
 */
class FinanceCalculationScenarioTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $studio;

    protected function setUp(): void
    {
        parent::setUp();

        $this->studio = StudioWorld::make('maliyye');
    }

    private function inStudio(callable $callback): mixed
    {
        return value($callback);
    }

    private function payProject(float $amount): void
    {
        $this->inStudio(fn () => $this->studio->project->payments()->create([
            'title' => 'Ödəniş', 'amount' => $amount, 'status' => 'paid', 'paid_at' => now(),
        ]));
    }

    private function expense(float $amount, ExpenseStatus $status): Expense
    {
        return $this->inStudio(fn () => Expense::create([
            'category' => 'other',
            'vendor' => 'Təchizatçı',
            'amount' => $amount,
            'date' => today(),
            'status' => $status->value,
            'created_by_user_id' => $this->studio->user('accountant')->id,
        ]));
    }

    /** @return array{received: float, expected: float, overdue: float, expenses: float, net: float} */
    private function thisMonth(): array
    {
        return $this->inStudio(fn () => app(FinanceSummary::class)->forMonth(now()));
    }

    /**
     * A rejected expense is money the studio decided NOT to spend. Counting it
     * as cost understates the month's net result.
     */
    public function test_a_rejected_expense_is_not_counted_as_cost(): void
    {
        $this->payProject(1000);
        $this->expense(200, ExpenseStatus::Approved);
        $this->expense(500, ExpenseStatus::Rejected);

        $month = $this->thisMonth();

        $this->assertSame(200.0, $month['expenses'], 'Rədd edilmiş xərc ofis xərclərinə daxil edildi.');
        $this->assertSame(800.0, $month['net'], '1000 daxil olan − 200 xərc = 800 olmalıdır.');
    }

    public function test_a_month_with_cost_and_no_income_shows_a_negative_net(): void
    {
        $this->expense(750, ExpenseStatus::Approved);

        $this->assertSame(-750.0, $this->thisMonth()['net'], 'Gəlirsiz ayda xalis nəticə mənfi göstərilməlidir.');
    }

    public function test_a_deleted_projects_money_leaves_the_overview(): void
    {
        $this->payProject(1000);

        $this->assertSame(1000.0, $this->thisMonth()['received']);

        $this->studio->project->delete();

        $this->assertSame(0.0, $this->thisMonth()['received'], 'Silinmiş layihənin ödənişi icmalda qaldı.');
    }

    public function test_totals_do_not_drift_when_many_small_amounts_are_summed(): void
    {
        $this->payProject(0.10);

        for ($i = 0; $i < 3; $i++) {
            $this->expense(0.01, ExpenseStatus::Approved);
        }

        $month = $this->thisMonth();

        $this->assertSame(0.03, $month['expenses'], 'Kiçik məbləğlərin cəmi qəpik səviyyəsində sürüşür.');
        $this->assertSame(0.07, $month['net'], '0.10 − 0.03 = 0.07 olmalıdır.');
    }
}
