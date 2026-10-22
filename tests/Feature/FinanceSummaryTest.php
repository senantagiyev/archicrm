<?php

namespace Tests\Feature;

use App\Enums\ExpenseStatus;
use App\Enums\PaymentStatus;
use App\Models\Client;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Project;
use App\Models\User;
use App\Services\Finance\FinanceSummary;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `FinanceSummary` — Dashboard və «Maliyyə icmalı»nın ortaq tərifləri
 * (docs/tasklar-2026-10-22.md). «Bu gün» 2026-10-15 (Asia/Baku).
 */
class FinanceSummaryTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-10-15 10:00:00', 'Asia/Baku'));
        $this->project = $this->makeProject('Ofis layihəsi');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_received_counts_paid_payments_by_paid_at_within_month_boundaries(): void
    {
        $this->paid(100, '2026-09-30 23:59:59');   // sentyabr
        $this->paid(200, '2026-10-01 00:00:00');   // oktyabrın ilk anı
        $this->paid(300, '2026-10-31 23:59:59');   // oktyabrın son anı
        $this->paid(400, '2026-11-01 00:00:00');   // noyabr

        $summary = app(FinanceSummary::class);

        $this->assertSame(500.0, $summary->forMonth(CarbonImmutable::create(2026, 10, 1))['received']);
        $this->assertSame(100.0, $summary->forMonth(CarbonImmutable::create(2026, 9, 1))['received']);
        $this->assertSame(400.0, $summary->forMonth(CarbonImmutable::create(2026, 11, 1))['received']);
    }

    public function test_month_is_taken_from_the_given_date_not_shifted_by_its_timezone(): void
    {
        $this->paid(250, '2026-10-31 23:30:00');

        // 31 oktyabr 22:30 UTC — Bakıda artıq 1 noyabrdır, amma çağıran «oktyabr» deyir.
        $month = CarbonImmutable::parse('2026-10-31 22:30:00', 'UTC');

        $this->assertSame(250.0, app(FinanceSummary::class)->forMonth($month)['received']);
    }

    public function test_payment_paid_late_counts_as_received_in_the_paid_month_and_is_not_overdue(): void
    {
        $this->payment(700, due: '2026-09-10', status: PaymentStatus::Paid, paidAt: '2026-10-05 12:00:00');

        $summary = app(FinanceSummary::class);
        $october = $summary->forMonth(CarbonImmutable::create(2026, 10, 1));
        $september = $summary->forMonth(CarbonImmutable::create(2026, 9, 1));

        $this->assertSame(700.0, $october['received']);
        $this->assertSame(0.0, $october['overdue']);
        $this->assertSame(0.0, $september['received']);
        $this->assertSame(0.0, $september['expected']);
    }

    public function test_expected_is_unpaid_due_in_month_from_today_onwards(): void
    {
        $this->payment(10, due: '2026-10-14');  // dünən — gecikib, gözlənilən deyil
        $this->payment(20, due: '2026-10-15');  // bu gün — gözlənilir
        $this->payment(30, due: '2026-10-31');  // ayın sonu
        $this->payment(40, due: '2026-11-01');  // növbəti ay
        $this->payment(50, due: '2026-10-20', status: PaymentStatus::Paid, paidAt: '2026-10-10 09:00:00');
        $this->payment(60, due: null);           // tarixsiz — heç bir sütuna düşmür

        $summary = app(FinanceSummary::class);

        $this->assertSame(50.0, $summary->forMonth(CarbonImmutable::create(2026, 10, 1))['expected']);
        $this->assertSame(40.0, $summary->forMonth(CarbonImmutable::create(2026, 11, 1))['expected']);
        // Keçmiş ayda «gözlənilən» olmur.
        $this->assertSame(0.0, $summary->forMonth(CarbonImmutable::create(2026, 9, 1))['expected']);
        $this->assertSame(60.0, $summary->undatedUnpaidTotal());
    }

    public function test_overdue_is_all_unpaid_past_due_without_month_limit_and_ignores_stale_status(): void
    {
        $this->payment(100, due: '2026-08-01');
        $this->payment(200, due: '2026-10-14');
        $this->payment(300, due: '2026-10-15');  // bu gün — hələ gecikməyib
        $this->payment(400, due: '2026-08-02', status: PaymentStatus::Paid, paidAt: '2026-09-01 10:00:00');

        // Gecə əmri işləməyib: status «pending» qalıb, tarix isə keçib.
        $stale = $this->payment(50, due: '2026-10-20');
        DB::table('payments')->where('id', $stale->id)->update(['due_date' => '2026-10-01', 'status' => 'pending']);

        $summary = app(FinanceSummary::class);

        foreach ([[2026, 10], [2026, 6], [2027, 1]] as [$year, $month]) {
            $this->assertSame(350.0, $summary->forMonth(CarbonImmutable::create($year, $month, 1))['overdue'], "{$year}-{$month}");
        }
    }

    public function test_overdue_crosses_months_when_time_passes(): void
    {
        $this->payment(900, due: '2026-10-31');

        $summary = app(FinanceSummary::class);
        $this->assertSame(900.0, $summary->forMonth(CarbonImmutable::create(2026, 10, 1))['expected']);
        $this->assertSame(0.0, $summary->forMonth(CarbonImmutable::create(2026, 10, 1))['overdue']);

        Carbon::setTestNow(Carbon::parse('2026-11-03 09:00:00', 'Asia/Baku'));

        $this->assertSame(0.0, $summary->forMonth(CarbonImmutable::create(2026, 10, 1))['expected']);
        $this->assertSame(900.0, $summary->forMonth(CarbonImmutable::create(2026, 11, 1))['overdue']);
        // İl cədvəlində gecikmə plan tarixinin ayına (oktyabr) yazılır.
        $rows = collect($summary->yearTable(2026))->keyBy(fn ($row) => $row['month']->month);
        $this->assertSame(900.0, $rows[10]['overdue']);
        $this->assertSame(0.0, $rows[11]['overdue']);
    }

    public function test_expenses_are_office_expenses_of_the_month_excluding_rejected_and_deleted(): void
    {
        $this->expense(100, '2026-10-01');
        $this->expense(200, '2026-10-31');
        $this->expense(400, '2026-09-30');
        $this->expense(800, '2026-10-10', ExpenseStatus::Rejected);
        $this->expense(1600, '2026-10-12')->delete();
        $this->expense(50, '2026-10-20', ExpenseStatus::Paid);

        $result = app(FinanceSummary::class)->forMonth(CarbonImmutable::create(2026, 10, 1));

        $this->assertSame(350.0, $result['expenses']);
    }

    public function test_net_is_received_minus_expenses_and_can_be_negative(): void
    {
        $this->paid(1000, '2026-10-02 10:00:00');
        $this->expense(1500.25, '2026-10-03');

        $result = app(FinanceSummary::class)->forMonth(CarbonImmutable::create(2026, 10, 1));

        $this->assertSame(['received' => 1000.0, 'expected' => 0.0, 'overdue' => 0.0, 'expenses' => 1500.25, 'net' => -500.25], $result);
    }

    public function test_payments_of_deleted_projects_are_not_counted(): void
    {
        $gone = $this->makeProject('Silinən layihə');
        $this->paid(100, '2026-10-02 10:00:00', $gone);
        $this->payment(200, due: '2026-10-01', project: $gone);
        $this->payment(300, due: '2026-10-20', project: $gone);
        $gone->delete();

        $result = app(FinanceSummary::class)->forMonth(CarbonImmutable::create(2026, 10, 1));

        $this->assertSame(0.0, $result['received']);
        $this->assertSame(0.0, $result['overdue']);
        $this->assertSame(0.0, $result['expected']);
    }

    public function test_year_table_partitions_without_double_counting(): void
    {
        $this->paid(100, '2026-03-05 10:00:00');
        $this->payment(200, due: '2026-03-20');              // gecikib (mart)
        $this->payment(300, due: '2026-10-25');              // gözlənilir (oktyabr)
        $this->payment(400, due: '2025-12-31');              // keçən ilin gecikməsi
        $this->expense(50, '2026-03-01');

        $summary = app(FinanceSummary::class);
        $rows = collect($summary->yearTable(2026));

        $this->assertCount(12, $rows);
        $this->assertSame(100.0, $rows->sum('received'));
        $this->assertSame(300.0, $rows->sum('expected'));
        $this->assertSame(200.0, $rows->sum('overdue'));   // yalnız 2026-cı ilin plan tarixləri
        $this->assertSame(50.0, $rows->sum('expenses'));
        $this->assertSame(600.0, $summary->overdueTotal()); // 200 + 400
        $this->assertSame(50.0, $rows[2]['net']);            // mart: 100 − 50
    }

    public function test_project_income_splits_unpaid_schedule_into_expected_and_overdue(): void
    {
        $this->project->update(['budget_plan' => 10000]);
        $this->paid(3000, '2026-10-01 10:00:00');
        $this->payment(2000, due: '2026-11-01');
        $this->payment(1000, due: '2026-10-01');
        $this->payment(500, due: null);

        $noContract = $this->makeProject('Müqaviləsiz');
        $this->paid(100, '2026-10-01 10:00:00', $noContract);

        $empty = $this->makeProject('Boş layihə'); // nə ödəniş, nə müqavilə — siyahıda yoxdur

        $rows = collect(app(FinanceSummary::class)->projectIncome())->keyBy(fn ($row) => $row['project']->id);

        $this->assertFalse($rows->has($empty->id));
        $this->assertSame([10000.0, 3000.0, 7000.0, 2500.0, 1000.0], [
            $rows[$this->project->id]['contract'],
            $rows[$this->project->id]['received'],
            $rows[$this->project->id]['balance'],
            $rows[$this->project->id]['expected'],
            $rows[$this->project->id]['overdue'],
        ]);
        $this->assertNull($rows[$noContract->id]['contract']);
        $this->assertNull($rows[$noContract->id]['balance']);
        $this->assertSame(100.0, $rows[$noContract->id]['received']);
    }

    public function test_upcoming_query_covers_today_through_thirty_days(): void
    {
        $this->payment(1, due: '2026-10-14');
        $this->payment(2, due: '2026-10-15');
        $this->payment(3, due: '2026-11-14');
        $this->payment(4, due: '2026-11-15');
        $this->payment(5, due: '2026-10-20', status: PaymentStatus::Paid, paidAt: '2026-10-01 10:00:00');

        $this->assertSame(5.0, (float) FinanceSummary::upcomingQuery(30)->sum('amount'));
    }

    private function makeProject(string $name, string $suffix = 'x'): Project
    {
        $manager = User::query()->firstOrCreate(
            ['email' => "pm-{$suffix}@test.az"],
            ['name' => 'PM', 'password' => 'secret123', 'role' => 'project_manager'],
        );
        $client = Client::create(['name' => $name.' müştərisi', 'status' => 'client']);

        return Project::create([
            'client_id' => $client->id, 'name' => $name, 'type' => 'apartment',
            'status' => 'active', 'manager_user_id' => $manager->id,
        ]);
    }

    private function paid(float $amount, string $paidAt, ?Project $project = null): Payment
    {
        return $this->payment($amount, due: substr($paidAt, 0, 10), status: PaymentStatus::Paid, paidAt: $paidAt, project: $project);
    }

    private function payment(float $amount, ?string $due, PaymentStatus $status = PaymentStatus::Pending, ?string $paidAt = null, ?Project $project = null): Payment
    {
        return ($project ?? $this->project)->payments()->create([
            'title' => 'Ödəniş '.$amount,
            'amount' => $amount,
            'due_date' => $due,
            'status' => $status,
            'paid_at' => $paidAt,
        ]);
    }

    private function expense(float $amount, string $date, ExpenseStatus $status = ExpenseStatus::Approved): Expense
    {
        return Expense::create([
            'category' => 'rent',
            'amount' => $amount,
            'date' => $date,
            'status' => $status,
        ]);
    }
}
