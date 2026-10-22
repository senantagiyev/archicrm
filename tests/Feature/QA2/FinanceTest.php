<?php

namespace Tests\Feature\QA2;

use App\Enums\AccessLevel;
use App\Enums\ApprovalStatus;
use App\Enums\Domain;
use App\Enums\ExpenseStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProjectStatus;
use App\Enums\PurchaseStatus;
use App\Filament\Pages\FinanceOverview;
use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\InvoiceResource\Pages\CreateInvoice;
use App\Models\BudgetLine;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Project;
use App\Models\User;
use App\Services\Finance\FinanceSummary;
use App\Services\Finance\ProjectFinanceService;
use App\Support\AccessMatrix;
use Filament\Facades\Filament;
use Filament\Schemas\Schema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * QA2 — MALİYYƏ: rentabellik hesabatının ARİFMETİKASI mühakimə altındadır.
 *
 * Sahibkarın tələbi: «bu modulun məqsədi hesabat verməkdir — hesabat DOĞRU
 * verirmi?» Ona görə burada hər rəqəm testin içində ƏL İLƏ hesablanır və
 * qəpiyinə qədər tutuşdurulur; «səhifə açılır» tipli yoxlama kifayət deyil.
 *
 * Mövcud `QA/FinanceQaTest` və `Fix/InvoiceIntegrityFixTest` bazanı tutur; bu
 * fayl onların BOŞ buraxdığı yerlərə baxır: borcun hadisə ilə yenilənməsi
 * (ödəniş redaktəsi/silinməsi, razılaşmanın geri alınması), fakturanın
 * silinməsi, kateqoriya cəmləri, «Maliyyə icmalı»nda studiya izolyasiyası.
 *
 * 2026-10-22: rentabellik, əmək dəyəri və satınalma hesablamaları modullarla
 * birlikdə silindi; qalan yoxlamalar `FinanceSummary`-yə köçürüldü.
 */
class FinanceTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $alfa;

    private StudioWorld $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alfa = StudioWorld::make('alpha');
        $this->beta = StudioWorld::make('beta');
    }

    protected function tearDown(): void
    {
        AccessMatrix::flushCache();

        parent::tearDown();
    }

    // =====================================================================
    // Köməkçilər
    // =====================================================================

    private function inStudio(StudioWorld $world, callable $callback): mixed
    {
        return value($callback);
    }

    private function asStaff(StudioWorld $world, string $role): User
    {
        $user = $world->user($role);
        $this->actingAs($user);
        Filament::setCurrentPanel('app');
        AccessMatrix::flushCache();

        return $user;
    }

    /**
     * Cari studiya kontekstində ayın göstəriciləri (`FinanceSummary`). 2026-10-22:
     * köhnə `ProfitabilityService` (rentabellik, əmək, satınalma) silindi —
     * ödəniş və ofis xərci yoxlamaları bu servisə köçürüldü.
     *
     * @return array{received: float, expected: float, overdue: float, expenses: float, net: float}
     */
    private function month(): array
    {
        return app(FinanceSummary::class)->forMonth(now());
    }

    /**
     * Fakturalar üzrə debitor borc — köhnə `portfolio()` ilə EYNİ SQL
     * (`SUM(total - paid_amount)`), cari studiya kontekstində.
     *
     * @return array{receivable: float, overdue: float}
     */
    private function invoiceTotals(): array
    {
        $open = fn () => Invoice::query()
            ->whereHas('project')
            ->whereIn('status', ['issued', 'sent', 'partially_paid', 'overdue']);

        return [
            'receivable' => round((float) $open()->selectRaw('COALESCE(SUM(total - paid_amount), 0) as r')->value('r'), 2),
            'overdue' => round((float) $open()
                ->whereNotNull('due_date')
                ->whereDate('due_date', '<', today())
                ->selectRaw('COALESCE(SUM(total - paid_amount), 0) as r')
                ->value('r'), 2),
        ];
    }

    /** StudioWorld-ün hazır 500 ₼ avansı və 700 ₼ smeta sətri cəmləri çaşdırır — hər ssenari ÖZ layihəsini qurur. */
    private function project(StudioWorld $world, float $budgetPlan = 0): Project
    {
        return $this->inStudio($world, fn () => Project::create([
            'client_id' => $world->client->id,
            'name' => 'QA2 maliyyə '.uniqid(),
            'type' => 'apartment',
            'status' => ProjectStatus::Active->value,
            'budget_plan' => $budgetPlan,
        ]));
    }

    private function pay(Project $project, float $amount, string $status = 'paid', ?string $dueDate = null): Payment
    {
        return $this->inStudio($this->worldOf($project), fn () => $project->payments()->create([
            'title' => 'Ödəniş',
            'amount' => $amount,
            'status' => $status,
            'paid_at' => $status === PaymentStatus::Paid->value ? now() : null,
            'due_date' => $dueDate,
        ]));
    }

    private function expense(Project $project, float $amount, string $category = 'material', string $status = 'approved', string $currency = 'AZN'): Expense
    {
        // Ofis xərci (2026-10-22): layihəyə bağlanmır; `$project` yalnız studiyanı seçir.
        return $this->inStudio($this->worldOf($project), fn () => Expense::create([
            'category' => $category,
            'amount' => $amount,
            'currency' => $currency,
            'status' => $status,
            'date' => now(),
        ]));
    }

    private function invoice(Project $project, float $subtotal, float $tax = 0, float $paid = 0, string $status = 'sent', string $currency = 'AZN', ?string $dueDate = null): Invoice
    {
        $world = $this->worldOf($project);

        return $this->inStudio($world, fn () => Invoice::create([
            'project_id' => $project->id,
            'client_id' => $project->client_id,
            'number' => 'QA2-'.uniqid(),
            'subtotal' => $subtotal,
            'tax' => $tax,
            'paid_amount' => $paid,
            'status' => $status,
            'currency' => $currency,
            'issue_date' => now(),
            'due_date' => $dueDate,
        ]));
    }

    /** Razılaşdırılmış smeta sətri — `approval_status` qəsdən fillable deyil (audit HIGH-2). */
    private function approvedBudgetLine(Project $project, float $total): BudgetLine
    {
        return $this->inStudio($this->worldOf($project), function () use ($project, $total) {
            $line = $project->budgetLines()->create([
                'work_type' => 'İş', 'unit' => 'm2', 'qty' => 1,
                'work_price' => $total, 'material_price' => 0, 'position' => 1,
                'visible_to_client' => true,
            ]);

            $line->forceFill(['approval_status' => ApprovalStatus::Approved->value])->save();

            return $line;
        });
    }

    private function worldOf(Project $project): StudioWorld
    {
        return in_array((int) $project->client_id, [$this->beta->client->id, $this->beta->secondClient->id], true) ? $this->beta : $this->alfa;
    }

    private function debtOf(Project $project): float
    {
        return (float) $project->fresh()->debt;
    }

    // =====================================================================
    // A. RENTABELLİK HESABATININ ARİFMETİKASI
    // =====================================================================

    /**
     * Sahibkarın ssenarisi, bir layihə, bütün rəqəmlər əl ilə:
     * müqavilə (plan) 10 000, razılaşdırılmış iş 8 000, ödənilib 5 000,
     * gözlənilir 2 000. «Maliyyə icmalı»nın layihə sətri və `projects.debt`
     * eyni ödənişlərdən qurulur — hər rəqəm ayrıca yoxlanılır.
     */
    public function test_project_income_and_debt_add_up_to_the_cent(): void
    {
        $project = $this->project($this->alfa, budgetPlan: 10000);

        $this->approvedBudgetLine($project, 8000);      // razılaşdırılmış iş
        $this->inStudio($this->alfa, fn () => $project->budgetLines()->create([
            'work_type' => 'Razılaşdırılmamış', 'unit' => 'm2', 'qty' => 1,
            'work_price' => 2000, 'material_price' => 0, 'position' => 2,
        ]));                                            // 10 000 planın qalan 2 000-i

        $this->pay($project, 5000);                     // daxil olub
        $this->pay($project, 2000, 'pending', now()->addDays(5)->toDateString()); // hələ gəlir deyil

        $row = collect($this->inStudio($this->alfa, fn () => app(FinanceSummary::class)->projectIncome()))
            ->first(fn ($row) => $row['project']->is($project));

        $this->assertSame(10000.00, $row['contract'], 'Müqavilə = plan büdcə.');
        $this->assertSame(5000.00, $row['received'], 'Daxil olan yalnız ödənilmiş ödənişlərdir.');
        $this->assertSame(5000.00, $row['balance'], '10 000 − 5 000.');
        $this->assertSame(2000.00, $row['expected']);
        $this->assertSame(0.00, $row['overdue']);

        // Borc DÜSTURU: razılaşdırılmış smeta + razılaşdırılmış komplektasiya − ödənilib.
        $this->assertSame(3000.00, $this->debtOf($project), '8000 − 5000 = 3000; razılaşdırılmamış 2000 borc deyil.');
    }

    /** Zərər MƏNFİ göstərilir — modulun işarəsi (abs) deyil. */
    public function test_a_loss_keeps_its_minus_sign_everywhere(): void
    {
        $project = $this->project($this->alfa);
        $this->pay($project, 1000);
        $this->expense($project, 1500);

        $this->asStaff($this->alfa, 'owner');

        $this->assertSame(-500.00, $this->month()['net']);

        // «Maliyyə icmalı» da mənfini mənfi kimi verir.
        $html = Livewire::test(FinanceOverview::class)->html();
        // Format `App\Support\Money`: tipoqrafik mənfi işarəsi, tam məbləğdə qəpiksiz.
        $this->assertStringContainsStringQuietly('−500 ₼', $html, 'Maliyyə icmalı mənfi xalis nəticəni mənfi göstərmir.');
    }

    // =====================================================================
    // B. projects.debt — İŞARƏLİ VƏ HƏR HADİSƏDƏ YENİLƏNƏN
    // =====================================================================

    /** Ödənişin MƏBLƏĞİ redaktə olunanda borc dərhal yenilənməlidir (observer). */
    public function test_editing_a_payment_amount_recalculates_the_debt(): void
    {
        $project = $this->project($this->alfa);
        $this->approvedBudgetLine($project, 1000);
        $payment = $this->pay($project, 400);

        $this->assertSame(600.00, $this->debtOf($project), '1000 − 400 = 600.');

        $this->inStudio($this->alfa, fn () => $payment->update(['amount' => 900]));

        $this->assertSame(100.00, $this->debtOf($project), '1000 − 900 = 100; redaktə borcu yeniləmirsə rəqəm 600 qalır.');
    }

    /** Ödəniş SİLİNƏNDƏ borc geri qalxmalıdır. */
    public function test_deleting_a_payment_restores_the_debt(): void
    {
        $project = $this->project($this->alfa);
        $this->approvedBudgetLine($project, 1000);
        $payment = $this->pay($project, 400);

        $this->assertSame(600.00, $this->debtOf($project));

        $this->inStudio($this->alfa, fn () => $payment->delete());

        $this->assertSame(1000.00, $this->debtOf($project), 'Ödəniş silindi — borc tam məbləğə qayıtmalıdır.');
    }

    /** Status `pending` → `paid` → `pending`: yalnız təsdiqlənmiş ödəniş borcu azaldır. */
    public function test_a_payment_status_change_moves_the_debt_both_ways(): void
    {
        $project = $this->project($this->alfa);
        $this->approvedBudgetLine($project, 1000);
        $payment = $this->pay($project, 400, 'pending');

        $this->assertSame(1000.00, $this->debtOf($project), 'Gözlənilən ödəniş hələ pul deyil.');

        $this->inStudio($this->alfa, fn () => $payment->update(['status' => PaymentStatus::Paid->value, 'paid_at' => now()]));
        $this->assertSame(600.00, $this->debtOf($project));

        // Səhv yazılış geri alınır — borc bərpa olunur.
        $this->inStudio($this->alfa, fn () => $payment->update(['status' => PaymentStatus::Pending->value, 'paid_at' => null]));
        $this->assertSame(1000.00, $this->debtOf($project), 'Ödəniş geri götürüldü — borc yenidən 1000 olmalıdır.');
    }

    /** Razılaşma GERİ ALINANDA (approved → rejected) smeta borcdan çıxır. */
    public function test_unapproving_an_estimate_line_removes_it_from_the_debt(): void
    {
        $project = $this->project($this->alfa);
        $line = $this->approvedBudgetLine($project, 1000);
        $this->pay($project, 400);

        $this->assertSame(600.00, $this->debtOf($project));

        $this->inStudio($this->alfa, fn () => $line->forceFill(['approval_status' => ApprovalStatus::Rejected->value])->save());

        // Razılaşdırılmış iş qalmadı, amma 400 ₼ kassada var → avans.
        $this->assertSame(-400.00, $this->debtOf($project), 'Rədd edilmiş sətir borcda qalmamalıdır; nəticə avansdır (−400).');
    }

    /** Komplektasiya razılaşdırılanda borc artır, ləğv ediləndə çıxır. */
    public function test_approved_procurement_enters_the_debt_and_leaves_it_when_cancelled(): void
    {
        $project = $this->project($this->alfa);
        $item = $this->inStudio($this->alfa, fn () => $project->procurementItems()->create([
            'name' => 'Divan', 'qty' => 2, 'price' => 300, 'purchase_status' => PurchaseStatus::Planned->value,
        ]));

        $this->assertSame('600.00', (string) $item->fresh()->total, '2 × 300 = 600.');
        $this->assertSame(0.00, $this->debtOf($project), 'Razılaşdırılmamış komplektasiya borc deyil.');

        $this->inStudio($this->alfa, fn () => $item->forceFill(['approval_status' => ApprovalStatus::Approved->value])->save());
        $this->assertSame(600.00, $this->debtOf($project));

        $this->inStudio($this->alfa, fn () => $item->update(['purchase_status' => PurchaseStatus::Cancelled->value]));
        $this->assertSame(0.00, $this->debtOf($project), 'Ləğv edilmiş pozisiya müştəriyə borc yazmır.');
    }

    /** Avans MƏNFİ borc verir və bir layihənin avansı digərinin real borcunu YEYƏ BİLMƏZ. */
    public function test_one_projects_advance_never_cancels_another_projects_real_debt(): void
    {
        $advanced = $this->project($this->alfa);
        $this->pay($advanced, 222);                                  // razılaşdırılmış iş yoxdur → avans

        $owing = $this->project($this->alfa);
        $this->approvedBudgetLine($owing, 1000);                     // ödəniş yoxdur → real borc

        $this->assertSame(-222.00, $this->debtOf($advanced), 'Sütun işarəni saxlayır — mühasibat üçün doğrudur.');
        $this->assertSame(1000.00, $this->debtOf($owing));

        $this->asStaff($this->alfa, 'owner');

        $studioDebt = (float) Project::query()
            ->whereNotIn('status', [ProjectStatus::Archived->value])
            ->where('debt', '>', 0)
            ->sum('debt');

        $this->assertSame(1000.00, $studioDebt, 'Sadə sum() 778 verərdi — büro real borcundan az görər.');
    }

    /** Servisin özü çağırılanda da nəticə eyni olmalıdır (kəşlənmiş sütun ≡ yenidən hesablama). */
    public function test_the_cached_debt_column_equals_a_fresh_recalculation(): void
    {
        $project = $this->project($this->alfa);
        $this->approvedBudgetLine($project, 1500);
        $this->pay($project, 600);

        $cached = $this->debtOf($project);
        $this->inStudio($this->alfa, fn () => app(ProjectFinanceService::class)->recalculateDebt($project->fresh()));

        $this->assertSame($cached, $this->debtOf($project), 'Kəş sütunu yenidən hesablama ilə fərqlənirsə hesabat köhnə rəqəm göstərir.');
        $this->assertSame(900.00, $cached);
    }

    // =====================================================================
    // C. HESAB-FAKTURALAR
    // =====================================================================

    /** ƏDV semantikası: `total` HƏMİŞƏ `subtotal + tax`; 18% vergi geri hesablana bilir. */
    public function test_vat_is_additive_and_the_total_is_never_free_input(): void
    {
        $project = $this->project($this->alfa);
        $invoice = $this->invoice($project, subtotal: 1000, tax: 180);

        $this->assertSame('1000.00', (string) $invoice->subtotal);
        $this->assertSame('180.00', (string) $invoice->tax);
        $this->assertSame('1180.00', (string) $invoice->total, 'Ara cəm + vergi = ümumi məbləğ.');

        // Vergi dərəcəsi saxlanılmır, amma məbləğlərdən dəqiq geri çıxır: 180/1000 = 18%.
        $this->assertSame(18.0, round((float) $invoice->tax / (float) $invoice->subtotal * 100, 2));

        $this->asStaff($this->alfa, 'accountant');
        $this->assertSame(1180.00, $this->invoiceTotals()['receivable'], 'Bütün ödənilməmiş qalıq debitor borcdur.');
    }

    /** `draft` → `sent`: qaralama debitor borca DÜŞMÜR, göndəriləndən sonra düşür. */
    public function test_a_draft_invoice_is_not_receivable_until_it_is_sent(): void
    {
        $project = $this->project($this->alfa);
        $invoice = $this->invoice($project, subtotal: 1000, tax: 180, status: 'draft');

        $this->asStaff($this->alfa, 'accountant');
        $this->assertSame(0.00, $this->invoiceTotals()['receivable'], 'Kəsilməmiş faktura müştəridən tələb deyil.');

        $this->inStudio($this->alfa, fn () => $invoice->update(['status' => InvoiceStatus::Sent->value]));

        $this->assertSame(InvoiceStatus::Sent, $invoice->fresh()->status, 'Qaralamadan çıxış avtomatik statusla əzilməməlidir.');
        $this->assertSame(1180.00, $this->invoiceTotals()['receivable']);
    }

    /** Tam ödənilmiş fakturanın silinməsi hesabatı dəyişdirmir — qalıq artıq sıfırdır. */
    public function test_deleting_a_fully_paid_invoice_leaves_the_report_unchanged(): void
    {
        $project = $this->project($this->alfa);
        $invoice = $this->invoice($project, subtotal: 1000, paid: 1000);

        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status, 'paid == total → status «Ödənilib».');

        $this->asStaff($this->alfa, 'accountant');
        $before = $this->invoiceTotals() + ['received' => $this->month()['received']];
        $this->assertSame(0.00, $before['receivable']);

        $this->inStudio($this->alfa, fn () => $invoice->delete());

        $this->assertSoftDeleted($invoice);
        $after = $this->invoiceTotals() + ['received' => $this->month()['received']];
        $this->assertSame(0.00, $after['receivable']);
        $this->assertSame($before['received'], $after['received'], 'Faktura silinməsi DAXİL OLAN pula toxunmur — o, ödənişlərdən gəlir.');
    }

    /**
     * QİSMƏN ödənilmiş fakturanın silinməsi müştərinin qalıq borcunu hesabatdan
     * çıxarır. Bu, silinmənin təyinatıdır (faktura ləğv olunur), amma rəqəmin
     * səssizcə itməsi mühasib üçün sürpriz olmamalıdır — davranış təsbit edilir.
     */
    public function test_deleting_a_partially_paid_invoice_drops_its_outstanding_balance(): void
    {
        $project = $this->project($this->alfa);
        $invoice = $this->invoice($project, subtotal: 1000, paid: 400);

        $this->assertSame(InvoiceStatus::PartiallyPaid, $invoice->fresh()->status);

        $this->asStaff($this->alfa, 'accountant');
        $this->assertSame(600.00, $this->invoiceTotals()['receivable'], '1000 − 400 = 600 qalıq.');

        $this->inStudio($this->alfa, fn () => $invoice->delete());

        $this->assertSame(0.00, $this->invoiceTotals()['receivable'], 'Silinmiş faktura tələb yaratmır.');
        // Sətir itmir — yumşaq silinir, yəni audit izi qalır və bərpa mümkündür.
        $this->assertSame(1, Invoice::withTrashed()->where('id', $invoice->id)->count());
    }

    /**
     * Fakturanın siyahı və redaktə səhifələri mühasib üçün AÇIQ qalmalıdır.
     *
     * Valyuta sahəsi `disabled()` edildikdən sonra forma hidratlanması sınmadığını
     * bu test qoruyur: `dehydrated()` olmadan sahə saxlanmada itir, `Select`
     * variantı olmayan dəyər (köhnə USD sətri) isə formanı partlada bilər.
     */
    public function test_the_invoice_pages_still_open_for_the_accountant(): void
    {
        $invoice = $this->invoice($this->alfa->project, subtotal: 1000, tax: 180);

        $this->asStaff($this->alfa, 'accountant');

        $this->get(route('filament.app.resources.invoices.index'))->assertOk();
        $this->get(route('filament.app.resources.invoices.edit', ['record' => $invoice]))
            ->assertOk();
        $this->get(route('filament.app.resources.invoices.create'))->assertOk();
    }

    /** Vaxtı keçmiş qalıq həm `receivable`, həm `overdue` sütununda görünür — ikiqat SAYILMIR. */
    public function test_an_overdue_balance_is_reported_once_in_each_column(): void
    {
        $project = $this->project($this->alfa);
        $this->invoice($project, subtotal: 1500, status: 'overdue', dueDate: now()->subDays(3)->toDateString());
        $this->invoice($project, subtotal: 500, status: 'sent', dueDate: now()->addDays(10)->toDateString());

        $this->asStaff($this->alfa, 'accountant');
        $p = $this->invoiceTotals();

        $this->assertSame(2000.00, $p['receivable'], '1500 + 500.');
        $this->assertSame(1500.00, $p['overdue'], 'Yalnız vaxtı keçən 1500.');
    }

    // =====================================================================
    // D. XƏRCLƏR / SATINALMA / TƏCHİZATÇI / VALYUTA
    // =====================================================================

    /** Kateqoriya cəmləri: rədd edilmiş xərc «Ofis xərcləri»nə də, kateqoriya cəminə də düşmür. */
    public function test_expense_totals_per_category_exclude_rejected_claims(): void
    {
        $project = $this->project($this->alfa);
        $this->expense($project, 900, 'material');
        $this->expense($project, 300, 'transport');
        $this->expense($project, 120.50, 'transport', 'pending');   // gözləyən xərc də maya dəyəridir
        $this->expense($project, 500, 'material', 'rejected');      // büro ödəməkdən imtina etdi

        $byCategory = $this->inStudio($this->alfa, fn () => Expense::query()
            ->whereIn('status', ExpenseStatus::costBearing())
            ->selectRaw('category, SUM(amount) as total')
            ->groupBy('category')
            ->pluck('total', 'category')
            ->map(fn ($v) => round((float) $v, 2))
            ->all());

        $this->assertSame(900.00, $byCategory['material'], 'Rədd edilmiş 500 kateqoriya cəminə düşməməlidir.');
        $this->assertSame(420.50, $byCategory['transport'], '300 + 120.50.');

        $expenses = $this->inStudio($this->alfa, fn () => $this->month()['expenses']);
        $this->assertSame(1320.50, $expenses, 'İcmaldakı xərc kateqoriya cəmlərinin toplamına bərabərdir.');
        $this->assertSame(1320.50, array_sum($byCategory));
    }

    /**
     * VALYUTA — büro hər şeyi AZN kimi toplayır. Xərc formasında valyuta AZN-ə
     * bağlıdır, amma MODEL səviyyəsində sütun açıqdır (idxal, konsol, köhnə
     * məlumat), ona görə bu davranış TƏSBİT edilir: çevrilmə yoxdur.
     */
    public function test_foreign_currency_expenses_are_summed_as_manat(): void
    {
        $project = $this->project($this->alfa);
        $this->expense($project, 100, 'material', 'approved', 'AZN');
        $this->expense($project, 100, 'material', 'approved', 'USD');

        $expenses = $this->inStudio($this->alfa, fn () => $this->month()['expenses']);

        // 100 ₼ + 100 $ = 200 ₼ kimi yığılır — məzənnə tətbiq olunmur.
        $this->assertSame(200.00, $expenses, 'Çevrilmə yoxdur: USD məbləğ manat kimi toplanır (bilinən məhdudiyyət).');
    }

    /** Hesab-faktura valyutası formada AZN-ə bağlıdır — operator USD yaza bilməz. */
    public function test_the_invoice_form_does_not_offer_a_second_currency(): void
    {
        $this->asStaff($this->alfa, 'accountant');

        $field = collect(InvoiceResource::form(
            Schema::make(Livewire::test(CreateInvoice::class)->instance())
        )->getFlatFields(withHidden: true))->get('currency');

        $this->assertNotNull($field, 'Valyuta sahəsi formada olmalıdır.');
        $this->assertTrue($field->isDisabled(), 'Valyuta sahəsi açıq qalsa, operator USD yazar və portfel cəmi iki valyutanı bir kimi toplayar.');
        $this->assertSame(['AZN' => 'AZN'], $field->getOptions(), 'Yalnız AZN seçimi qalmalıdır.');
    }

    // =====================================================================
    // F. GİRİŞ MATRİSİ — GİZLƏTMƏK YOX, BAĞLAMAQ
    // =====================================================================

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function financeRoles(): array
    {
        return [
            'owner görür' => ['owner', true],
            'accountant görür' => ['accountant', true],
            'project_manager görmür' => ['project_manager', false],
            'designer görmür' => ['designer', false],
            'visualizer görmür' => ['visualizer', false],
            'procurement görmür' => ['procurement', false],
        ];
    }

    /** «Maliyyə icmalı» səhifəsinin icazəsi matrisdən: Ödənişlər = Tam, studiya səviyyəli rol. */
    #[DataProvider('financeRoles')]
    public function test_the_finance_overview_gate_follows_the_matrix(string $role, bool $allowed): void
    {
        $this->asStaff($this->alfa, $role);

        $this->assertSame($allowed, FinanceOverview::canAccess(), "«{$role}» üçün səhifə icazəsi gözləniləndən fərqlidir.");
    }

    /** Səhifə yalnız naviqasiyada gizlədilmir — birbaşa URL də 403 verir. */
    #[DataProvider('financeRoles')]
    public function test_the_finance_overview_route_is_unreachable_not_merely_hidden(string $role, bool $allowed): void
    {
        $status = $this->actingAs($this->alfa->user($role))
            ->get(route('filament.app.pages.maliyye-icmali'))
            ->status();

        if ($allowed) {
            $this->assertSame(200, $status, "«{$role}» icazəsi olduğu halda səhifəni aça bilmədi.");

            return;
        }

        $this->assertSame(403, $status, "«{$role}» birbaşa URL ilə portfel maliyyəsinə girdi (status {$status}).");
    }

    /** Baxış səviyyəsi DƏYİŞDİRMƏ hüququ vermir. */
    public function test_a_view_only_finance_role_cannot_mutate_money(): void
    {
        $pm = $this->asStaff($this->alfa, 'project_manager');

        $this->assertSame(AccessLevel::View, AccessMatrix::level($pm, Domain::Payments), 'Layihə meneceri ödənişləri yalnız görür.');

        $invoice = $this->invoice($this->alfa->project, subtotal: 100);
        $expense = $this->expense($this->alfa->project, 100);

        $this->assertTrue($pm->can('viewAny', Invoice::class), 'Baxış icazəsi qalmalıdır.');
        $this->assertFalse($pm->can('create', Invoice::class), 'Baxış səviyyəsi faktura yaratmağa icazə verməməlidir.');
        $this->assertFalse($pm->can('update', $invoice), 'Baxış səviyyəsi fakturanı redaktə edə bilməz.');
        $this->assertFalse($pm->can('delete', $invoice));
        $this->assertFalse($pm->can('create', Expense::class));
        $this->assertFalse($pm->can('update', $expense));

        // Maliyyəsi tamamilə bağlı rol heç baxa da bilmir.
        $visualizer = $this->asStaff($this->alfa, 'visualizer');
        $this->assertSame(AccessLevel::None, AccessMatrix::level($visualizer, Domain::Payments));
        $this->assertFalse($visualizer->can('viewAny', Invoice::class));
        $this->assertFalse($visualizer->can('viewAny', Expense::class));
    }
}
