<?php

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Exports\PaymentsExport;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\FinanceOverview;
use App\Filament\Resources\BudgetLineResource\Pages\ListBudgetLines;
use App\Filament\Resources\ContractDocumentResource;
use App\Filament\Resources\ExpenseResource;
use App\Filament\Resources\ExpenseResource\Pages\ListExpenses;
use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\PaymentResource;
use App\Filament\Resources\PaymentResource\Pages\ListPayments;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Project;
use App\Models\User;
use App\Notifications\PaymentOverdue;
use App\Services\Finance\FinanceSummary;
use App\Support\AccessMatrix;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportRedirects\SupportRedirects;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * QA (maliyyə, 2026-10-22, dərin yoxlama) — hər test DƏQİQ ssenari qurur və
 * DƏQİQ rəqəmi yoxlayır. Tapılan səhvlər:
 *
 *  1. «Ödənişlər» siyahısı (tablar, alt cəmlər, Excel) silinmiş layihələrin
 *     ödənişlərini sayırdı, Maliyyə icmalı/Dashboard isə saymır — eyni süzgəc
 *     üçün «Gecikib» 500 ₼ vs icmal 300 ₼.
 *  2. «Xərclər» siyahısının «Cəm»i rədd edilmiş xərcləri də toplayırdı — ay
 *     üzrə 950 ₼ vs icmalın «Ofis xərcləri» 150 ₼.
 *  3. Eyni məbləğ üç formatda: Dashboard «12 500 ₼», icmal «12 500.00 ₼»,
 *     Filament cədvəlləri «12.500,00 ₼»; bildirişlər «12,500.00 ₼».
 *  4. Hesab-faktura ödəniş GÜNÜ (və qaralama) «Vaxtı keçib» görünürdü.
 *  5. İcmalın «Qalıq»ı (plan büdcəsi − daxil olan) müştərinin portalda gördüyü
 *     «Qalıq borc»dan fərqli idi; razılaşdırılmış smetası olan, ödəniş
 *     qrafiki olmayan layihə cədvəldə ümumiyyətlə yox idi.
 *  6. Smeta cədvəlinin «Cəm»i qaralama/rədd sətirlərini də toplayırdı — borca
 *     düşən (razılaşdırılmış) məbləğ heç yerdə görünmürdü.
 *
 * «Bu gün» 2026-10-15 10:00 (Asia/Baku).
 */
class FinanceQaDeepTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $studio;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-10-15 10:00:00', 'Asia/Baku'));
        Notification::fake();

        // StudioWorld: əsas layihədə 500 ₼ «Avans», plan tarixi 2026-10-22 (gözlənilir).
        $this->studio = StudioWorld::make('deepfin');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        AccessMatrix::flushCache();

        parent::tearDown();
    }

    // ── 1. Silinmiş layihə: siyahı = icmal ─────────────────────────────────────

    public function test_payments_list_totals_and_tabs_match_the_overview_when_a_project_is_deleted(): void
    {
        $overdue = $this->pay($this->studio->project, 300, due: '2026-10-01');
        $paid = $this->pay($this->studio->project, 200, due: '2026-10-01', paidAt: '2026-10-02 10:00:00');
        $goneOverdue = $this->pay($this->studio->otherProject, 200, due: '2026-10-05');
        $gonePaid = $this->pay($this->studio->otherProject, 1000, due: '2026-10-01', paidAt: '2026-10-03 10:00:00');
        $this->studio->otherProject->delete();

        $summary = app(FinanceSummary::class)->forMonth(CarbonImmutable::create(2026, 10, 1));
        $this->assertSame(300.0, $summary['overdue']);
        $this->assertSame(200.0, $summary['received']);
        $this->assertSame(500.0, $summary['expected']);

        $this->asStaff('accountant');

        // Əvvəl: Cəmi 2 200, Ödənilib 1 200, Gecikib 500.
        Livewire::test(ListPayments::class)
            ->assertCanSeeTableRecords([$overdue, $paid, $this->studio->payment])
            ->assertCanNotSeeTableRecords([$goneOverdue, $gonePaid])
            ->assertTableColumnSummarySet('amount', 'total', 1000)
            ->assertTableColumnSummarySet('amount', 'paid', 200)
            ->assertTableColumnSummarySet('amount', 'pending', 500)
            ->assertTableColumnSummarySet('amount', 'overdue', 300);

        // «Gecikib» tabı + «Ödənilib / Oktyabr» süzgəci — icmalın kartları ilə eyni.
        Livewire::test(ListPayments::class)
            ->set('activeTab', PaymentStatus::Overdue->value)
            ->assertTableColumnSummarySet('amount', 'total', $summary['overdue']);
        Livewire::test(ListPayments::class)
            ->filterTable('month', ['month' => '2026-10', 'basis' => 'paid'])
            ->assertTableColumnSummarySet('amount', 'total', $summary['received']);

        $tabs = Livewire::test(ListPayments::class)->instance()->getTabs();
        $this->assertSame(3, (int) $tabs['all']->getBadge());
        $this->assertSame(1, (int) $tabs[PaymentStatus::Overdue->value]->getBadge());
        $this->assertSame(1, (int) $tabs[PaymentStatus::Paid->value]->getBadge());

        // Lazım olanda silinmiş layihələrin ödənişləri süzgəclə açılır.
        Livewire::test(ListPayments::class)
            ->filterTable('deleted_projects', true)
            ->assertCanSeeTableRecords([$goneOverdue, $gonePaid])
            ->assertTableColumnSummarySet('amount', 'overdue', 500);
        Livewire::test(ListPayments::class)
            ->filterTable('deleted_projects', false)
            ->assertCanSeeTableRecords([$goneOverdue, $gonePaid])
            ->assertCanNotSeeTableRecords([$overdue, $paid]);
    }

    public function test_excel_export_follows_the_tab_and_hides_deleted_projects_with_real_numbers_and_dates(): void
    {
        $overdue = $this->pay($this->studio->project, 1250.5, due: '2026-10-01');
        $this->pay($this->studio->otherProject, 999, due: '2026-10-02');
        $this->studio->otherProject->delete();

        $this->asStaff('accountant');
        Excel::fake();

        Livewire::test(ListPayments::class)
            ->set('activeTab', PaymentStatus::Overdue->value)
            ->callAction('exportExcel');

        Excel::assertDownloaded('odenisler-2026-10-15.xlsx', function (PaymentsExport $export) use ($overdue): bool {
            $rows = $export->collection();
            $this->assertSame([$overdue->id], $rows->pluck('id')->all());

            $mapped = $export->map($rows->first());
            $this->assertSame(1250.5, $mapped[3]);                     // rəqəm — Excel-də toplanır
            $this->assertSame(46296.0, $mapped[4]);                    // 01.10.2026 — əsl Excel tarixi
            $this->assertNull($mapped[5]);
            $this->assertSame('Gecikib', $mapped[7]);
            $this->assertSame(14, $mapped[8]);
            $this->assertSame('#,##0.00', $export->columnFormats()['D']);

            return true;
        });
    }

    // ── 2. Defolt sıra ─────────────────────────────────────────────────────────

    public function test_default_order_shows_oldest_overdue_first_then_upcoming_then_undated_then_latest_paid(): void
    {
        $paidOld = $this->pay($this->studio->project, 10, due: '2026-01-01', paidAt: '2026-01-05 10:00:00');
        $paidNew = $this->pay($this->studio->project, 20, due: '2026-09-01', paidAt: '2026-10-10 10:00:00');
        $undated = $this->pay($this->studio->project, 30, due: null);
        $overdueOld = $this->pay($this->studio->project, 40, due: '2026-08-01');
        $overdueNew = $this->pay($this->studio->project, 50, due: '2026-10-14');
        $upcoming = $this->studio->payment; // 2026-10-22

        $this->asStaff('accountant');

        Livewire::test(ListPayments::class)
            ->assertCanSeeTableRecords([$overdueOld, $overdueNew, $upcoming, $undated, $paidNew, $paidOld], inOrder: true);
    }

    // ── 3. Pul formatı ─────────────────────────────────────────────────────────

    public function test_money_format_is_one_rule_everywhere(): void
    {
        $this->assertSame('12 500 ₼', Money::format(12500));
        $this->assertSame('12 500.50 ₼', Money::format('12500.50'));
        $this->assertSame('1 000 ₼', Money::format(999.999));
        $this->assertSame('0 ₼', Money::format(0.004));
        $this->assertSame('0 ₼', Money::format(null));
        $this->assertSame('−500.25 ₼', Money::format(-500.25));
        $this->assertSame('1 234 567.89 ₼', Money::format(1234567.891));
        $this->assertSame('100 USD', Money::format(100, 'USD'));
    }

    public function test_the_same_amount_reads_identically_on_dashboard_overview_and_payments_list(): void
    {
        $paid = $this->pay($this->studio->project, 12500, due: '2026-10-01', paidAt: '2026-10-03 10:00:00');
        $this->pay($this->studio->project, 2000.5, due: '2026-10-10');

        $this->asStaff('accountant');

        $dashboard = collect(Livewire::test(Dashboard::class)->instance()->financeTiles())->keyBy('key');
        $overview = app(FinanceOverview::class);
        $overview->month = '2026-10';

        $this->assertSame('12 500 ₼', $dashboard['received']['value']);
        $this->assertSame($dashboard['received']['value'], FinanceOverview::money($overview->summary()['received']));
        $this->assertSame('2 000.50 ₼', $dashboard['overdue']['value']);
        $this->assertSame($dashboard['overdue']['value'], FinanceOverview::money($overview->summary()['overdue']));

        Livewire::test(FinanceOverview::class)->assertSee('12 500 ₼')->assertDontSee('12 500.00 ₼');
        Livewire::test(ListPayments::class)
            ->assertTableColumnFormattedStateSet('amount', '12 500 ₼', $paid)
            ->assertSee('12 500 ₼')
            ->assertDontSee('12.500,00');
    }

    public function test_overdue_notification_uses_the_same_money_format(): void
    {
        $payment = $this->pay($this->studio->project, 12500, due: '2026-10-22');

        $mail = (new PaymentOverdue($payment))->toMail($this->studio->user('accountant'));
        $body = (new PaymentOverdue($payment))->toDatabase($this->studio->user('accountant'))['body'];

        $this->assertContains('Məbləğ: 12 500 ₼', $mail->introLines);
        $this->assertStringContainsString('(12 500 ₼)', $body);
    }

    // ── 4. Xərclər siyahısı = icmal ────────────────────────────────────────────

    public function test_expense_list_total_excludes_rejected_like_the_overview(): void
    {
        $this->expense(100, '2026-10-01', 'approved');
        $this->expense(50, '2026-10-31', 'pending');
        $this->expense(800, '2026-10-10', 'rejected');
        $this->expense(400, '2026-09-30', 'paid'); // sentyabr

        $overview = app(FinanceSummary::class)->forMonth(CarbonImmutable::create(2026, 10, 1));
        $this->assertSame(150.0, $overview['expenses']);

        $this->asStaff('accountant');

        // Əvvəl: «Cəm» 950 ₼ (rədd edilmiş 800 ₼ daxil).
        Livewire::test(ListExpenses::class)
            ->filterTable('month', '2026-10')
            ->assertTableColumnSummarySet('amount', 'cost', $overview['expenses'])
            ->assertTableColumnSummarySet('amount', 'rejected', 800);

        Livewire::test(ListExpenses::class)
            ->assertTableColumnSummarySet('amount', 'cost', 550);
    }

    // ── 5. Hesab-faktura gecikməsi ─────────────────────────────────────────────

    public function test_invoice_is_not_overdue_on_its_due_day_and_drafts_never_are(): void
    {
        $dueToday = $this->invoice(['due_date' => '2026-10-15', 'status' => InvoiceStatus::Sent]);
        $dueYesterday = $this->invoice(['due_date' => '2026-10-14', 'status' => InvoiceStatus::Sent]);
        $draft = $this->invoice(['due_date' => '2026-09-01', 'status' => InvoiceStatus::Draft]);

        $this->assertFalse($dueToday->fresh()->isOverdue(), 'Ödəniş günü — hələ gecikmə deyil (ödənişlər kimi).');
        $this->assertTrue($dueYesterday->fresh()->isOverdue());
        $this->assertFalse($draft->fresh()->isOverdue(), 'Qaralama müştəriyə getməyib — gecikə bilməz.');

        // Eyni günün ödənişi ilə eyni sərhəd.
        $payment = $this->pay($this->studio->project, 100, due: '2026-10-15');
        $this->assertSame(PaymentStatus::Pending, $payment->effectiveStatus());
    }

    // ── 6. Layihənin borcu = portalda müştərinin gördüyü ───────────────────────

    public function test_project_income_shows_exactly_the_debt_the_client_sees_in_the_portal(): void
    {
        $project = $this->studio->project;
        $project->update(['budget_plan' => 5000]); // brifdən gələn plan büdcəsi
        $this->approve($this->studio->budgetLine); // 10 × (50 + 20) = 700
        $this->approve($project->budgetLines()->create(['work_type' => 'Döşəmə', 'qty' => 1, 'work_price' => 300, 'material_price' => 0, 'position' => 2]));
        $this->pay($project, 250, due: '2026-10-01', paidAt: '2026-10-02 10:00:00');

        // Razılaşdırılmış smeta 1 000 − ödənilmiş 250 = 750.
        $this->assertSame(750.0, (float) $project->fresh()->debt);

        $rows = collect(app(FinanceSummary::class)->projectIncome())->keyBy(fn ($row) => $row['project']->id);
        $this->assertSame(750.0, $rows[$project->id]['debt']);
        // Köhnə «Qalıq» (5 000 − 250 = 4 750) müştərinin rəqəmi deyil — ekranda göstərilmir.
        $this->assertSame(4750.0, $rows[$project->id]['balance']);

        $this->actingAs($this->studio->portalUser, 'customer')
            ->get(route('portal.payments', $project))
            ->assertOk()
            ->assertSee('750.00 ₼');

        $this->asStaff('accountant');
        Livewire::test(FinanceOverview::class)
            ->assertSee('Müştərinin borcu')
            ->assertSee('Büdcə (plan)')
            ->assertSeeInOrder([$project->name, '5 000 ₼', '250 ₼', '500 ₼', '0 ₼', '750 ₼'])
            ->assertDontSee('4 750');
    }

    public function test_project_with_approved_smeta_but_no_payment_schedule_is_listed_and_advances_are_not_netted(): void
    {
        // Ödəniş qrafiki və plan büdcəsi YOXDUR, amma razılaşdırılmış smeta var.
        $owing = $this->newProject('Borclu layihə');
        $this->approve($owing->budgetLines()->create(['work_type' => 'Divar', 'qty' => 2, 'work_price' => 600, 'material_price' => 0, 'position' => 1]));

        // Müştəri smetadan əvvəl 400 ₼ ödəyib — avans.
        $advance = $this->newProject('Avanslı layihə');
        $this->pay($advance, 400, due: '2026-10-01', paidAt: '2026-10-01 12:00:00');

        $rows = collect(app(FinanceSummary::class)->projectIncome())->keyBy(fn ($row) => $row['project']->id);

        $this->assertTrue($rows->has($owing->id), 'Əvvəl bu layihə cədvəldə yox idi — 1 200 ₼ borc görünmürdü.');
        $this->assertSame(1200.0, $rows[$owing->id]['debt']);
        $this->assertSame(-400.0, $rows[$advance->id]['debt']);

        $this->asStaff('owner');
        $totals = app(FinanceOverview::class)->projectIncomeTotals();

        // Avans başqa müştərinin borcundan çıxılmır: 1 200 (+ StudioWorld layihələri 0), avans ayrıca 400.
        $this->assertSame(1200.0, $totals['debt']);
        $this->assertSame(400.0, $totals['advance']);

        Livewire::test(FinanceOverview::class)
            ->assertSeeInOrder(['Avanslı layihə', '400 ₼', 'avans'])
            ->assertSee('avanslar (ayrıca): 400 ₼');
    }

    // ── 7. Smeta: borca düşən cəm ayrıca ───────────────────────────────────────

    public function test_smeta_footer_shows_the_approved_total_that_drives_the_debt(): void
    {
        $project = $this->studio->project;
        $this->approve($project->budgetLines()->create(['work_type' => 'Tavan', 'qty' => 4, 'work_price' => 200, 'material_price' => 50, 'position' => 2]));
        $rejected = $project->budgetLines()->create(['work_type' => 'Rədd', 'qty' => 1, 'work_price' => 900, 'material_price' => 0, 'position' => 3]);
        $rejected->forceFill(['approval_status' => ApprovalStatus::Rejected->value])->save();

        // Qaralama 700 + razılaşdırılmış 1 000 + rədd 900.
        $this->assertSame(1000.0, (float) $project->fresh()->debt);

        $this->asStaff('accountant');

        Livewire::test(ListBudgetLines::class)
            ->filterTable('project_id', $project->id)
            ->assertTableColumnSummarySet('total', 'all', 2600)
            ->assertTableColumnSummarySet('total', 'approved', 1000);
    }

    // ── 8. «Ödənişi geri al» köhnə üsulu saxlamır ──────────────────────────────

    public function test_unmarking_a_payment_clears_its_method_and_the_debt_returns(): void
    {
        $this->approve($this->studio->budgetLine); // 700
        $payment = $this->studio->payment;

        $this->asStaff('accountant');

        Livewire::test(ListPayments::class)
            ->callTableAction('markPaid', $payment, data: ['paid_at' => '2026-10-14', 'method' => 'card'])
            ->assertHasNoTableActionErrors();
        $this->assertSame(200.0, (float) $this->studio->project->fresh()->debt); // 700 − 500

        Livewire::test(ListPayments::class)
            ->callTableAction('markUnpaid', $payment->fresh())
            ->assertHasNoTableActionErrors();

        $payment->refresh();
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertNull($payment->paid_at);
        $this->assertNull($payment->method);
        $this->assertSame(700.0, (float) $this->studio->project->fresh()->debt);
    }

    // ── 9. Portal: yalnız öz layihəsi, tarixsizlər sonda ───────────────────────

    public function test_portal_shows_only_own_project_payments_with_undated_last(): void
    {
        $undated = $this->pay($this->studio->project, 77, due: null);
        $this->pay($this->studio->project, 88, due: '2026-10-01');
        $this->pay($this->studio->otherProject, 4321, due: '2026-10-01');

        $portal = $this->actingAs($this->studio->portalUser, 'customer');

        $portal->get(route('portal.payments', $this->studio->project))
            ->assertOk()
            ->assertSeeInOrder(['88.00 ₼', '500.00 ₼', '77.00 ₼'])
            ->assertDontSee('4 321');

        $this->assertNotSame(200, $portal->get(route('portal.payments', $this->studio->otherProject))->getStatusCode());
        $this->assertSame('Ödəniş 77', $undated->title);
    }

    // ── 10. Kim nəyi görür ─────────────────────────────────────────────────────

    public function test_finance_screens_access_by_role(): void
    {
        $screens = [
            'overview' => fn () => FinanceOverview::canAccess(),
            'payments' => fn () => PaymentResource::canViewAny(),
            'expenses' => fn () => ExpenseResource::canViewAny(),
            'invoices' => fn () => InvoiceResource::canViewAny(),
            'contracts' => fn () => ContractDocumentResource::canViewAny(),
        ];

        $expected = [
            'owner' => ['overview' => true, 'payments' => true, 'expenses' => true, 'invoices' => true, 'contracts' => true],
            'accountant' => ['overview' => true, 'payments' => true, 'expenses' => true, 'invoices' => true, 'contracts' => true],
            // TZ §5.4: Ödənişlər = Baxış, yalnız öz layihələri; ofis xərcləri və icmal yoxdur.
            'project_manager' => ['overview' => false, 'payments' => true, 'expenses' => false, 'invoices' => true, 'contracts' => true],
            'designer' => ['overview' => false, 'payments' => false, 'expenses' => false, 'invoices' => false, 'contracts' => false],
            'visualizer' => ['overview' => false, 'payments' => false, 'expenses' => false, 'invoices' => false, 'contracts' => false],
            'procurement' => ['overview' => false, 'payments' => false, 'expenses' => false, 'invoices' => false, 'contracts' => false],
        ];

        foreach ($expected as $role => $map) {
            $this->asStaff($role);

            foreach ($screens as $screen => $check) {
                $this->assertSame($map[$screen], $check(), "{$role} → {$screen}");
            }
        }

        // Menecer yad layihənin ödənişini siyahıda görmür və «Ödənildi» düyməsi yoxdur.
        $foreign = $this->pay($this->studio->otherProject, 10, due: '2026-11-01');
        $this->asStaff('project_manager');
        Livewire::test(ListPayments::class)
            ->assertCanSeeTableRecords([$this->studio->payment])
            ->assertCanNotSeeTableRecords([$foreign])
            ->assertTableActionHidden('markPaid', $this->studio->payment);
    }

    // ── köməkçilər ─────────────────────────────────────────────────────────────

    private function pay(Project $project, float $amount, ?string $due, ?string $paidAt = null): Payment
    {
        return $project->payments()->create([
            'title' => 'Ödəniş '.$amount,
            'amount' => $amount,
            'due_date' => $due,
            'status' => $paidAt ? PaymentStatus::Paid : PaymentStatus::Pending,
            'paid_at' => $paidAt,
            'method' => $paidAt ? 'bank' : null,
        ]);
    }

    private function expense(float $amount, string $date, string $status): Expense
    {
        return Expense::create(['category' => 'rent', 'amount' => $amount, 'date' => $date, 'status' => $status]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function invoice(array $attributes): Invoice
    {
        return Invoice::create($attributes + [
            'project_id' => $this->studio->project->id,
            'client_id' => $this->studio->client->id,
            'number' => 'INV-'.uniqid(),
            'subtotal' => 1000,
            'tax' => 0,
            'paid_amount' => 0,
        ]);
    }

    private function approve(mixed $line): void
    {
        $line->forceFill(['approval_status' => ApprovalStatus::Approved->value])->save();
    }

    private function newProject(string $name): Project
    {
        return Project::create([
            'client_id' => $this->studio->client->id,
            'name' => $name,
            'type' => 'apartment',
            'status' => 'active',
            'manager_user_id' => $this->studio->user('project_manager')->id,
        ]);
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
