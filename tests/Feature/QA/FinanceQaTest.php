<?php

namespace Tests\Feature\QA;

use App\Enums\ExpenseStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Project;
use App\Services\Finance\FinanceSummary;
use App\Services\Finance\ProjectFinanceService;
use App\Support\Csv;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * QA — MALİYYƏ VƏ HESABATLARIN DÜZGÜNLÜYÜ.
 *
 * Müştərinin sualı: «rentabellik modulunun məqsədi hesabat verməkdir — bu modul
 * DOĞRU hesabat verirmi?». Ona görə burada səhifənin açılması yox, RƏQƏMİN
 * ÖZÜ yoxlanılır: hər ssenaridə gözlənilən məbləğ əl ilə hesablanıb şərhdə
 * yazılıb, sonra modulun verdiyi ilə tutuşdurulur.
 *
 * Tapıntılar `// QA TAPINTI:` şərhi ilə işarələnib və test onların HAZIRKİ
 * davranışını təsbit edir (characterisation) — yəni testlər yaşıldır, amma
 * assert-in yanındakı şərh rəqəmin niyə səhv olduğunu göstərir.
 *
 * Şərhində «— DÜZƏLDİLDİ» qeydi olan tapıntılar artıq məhsul kodunda bağlanıb
 * (`Invoice::booted()`, `Payment::booted()`); həmin testlər indi köhnə səhv
 * davranışın QAYITMADIĞINI qoruyur — qadağan edilmiş əməliyyat `RuntimeException`
 * atır və hesabat rəqəmi toxunulmaz qalır. Qeydsiz tapıntılar isə məhsul
 * qərarıdır (endirim/sətir sahələri, valyuta çevrilməsi, `budget_fact`) və
 * hələ də yalnız sənədləşdirilir.
 */
class FinanceQaTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $studio;

    protected function setUp(): void
    {
        parent::setUp();

        $this->studio = StudioWorld::make('alpha');
    }

    private function inStudio(callable $callback): mixed
    {
        return value($callback);
    }

    /**
     * Ayın göstəriciləri — «Maliyyə icmalı» və Dashboard-un ortaq mənbəyi.
     * 2026-10-22: köhnə `ProfitabilityService` (rentabellik, əmək, satınalma)
     * silindi; ödəniş və xərc yoxlamaları bu servisə köçürüldü.
     *
     * @return array{received: float, expected: float, overdue: float, expenses: float, net: float}
     */
    private function summary(): array
    {
        return $this->inStudio(fn () => app(FinanceSummary::class)->forMonth(now()));
    }

    /**
     * Fakturalar üzrə debitor borc — köhnə `portfolio()` ilə EYNİ SQL
     * (`SUM(total - paid_amount)`). Faktura invariantları modeldədir və qalır.
     *
     * @return array{receivable: float, overdue: float}
     */
    private function invoiceTotals(): array
    {
        return $this->inStudio(function (): array {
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
        });
    }

    private function upcoming30(): float
    {
        return $this->inStudio(fn () => round((float) FinanceSummary::upcomingQuery(30)->sum('amount'), 2));
    }

    private function project(): Project
    {
        return $this->studio->project->fresh();
    }

    private function pay(float $amount, string $status = 'paid', ?string $due = null): Payment
    {
        return $this->inStudio(fn () => $this->studio->project->payments()->create([
            'title' => 'Ödəniş',
            'amount' => $amount,
            'status' => $status,
            'paid_at' => $status === 'paid' ? now() : null,
            'due_date' => $due,
        ]));
    }

    private function expense(float $amount, ExpenseStatus $status = ExpenseStatus::Approved, ?string $currency = null): Expense
    {
        return $this->inStudio(fn () => Expense::create(array_filter([
            'category' => 'material',
            'vendor' => 'Təchizatçı',
            'amount' => $amount,
            'currency' => $currency,
            'date' => today(),
            'status' => $status->value,
            'created_by_user_id' => $this->studio->user('accountant')->id,
        ], fn ($v) => $v !== null)));
    }

    private function invoice(array $attributes): Invoice
    {
        return $this->inStudio(fn () => Invoice::create(array_merge([
            'project_id' => $this->studio->project->id,
            'client_id' => $this->studio->client->id,
            'number' => 'INV-'.uniqid(),
            'issue_date' => today(),
            'status' => InvoiceStatus::Sent->value,
        ], $attributes)));
    }

    /**
     * Qadağan edilmiş maliyyə əməliyyatını yoxlayır: model `RuntimeException`
     * atmalıdır, mesaj gözlənilən sahəni göstərməlidir.
     *
     * `$this->expectException()` QƏSDƏN istifadə olunmur — o, testi istisna
     * anında bitirir və ondan SONRA «bazada nə qaldı» sualına cavab verən
     * rəqəmli iddiaları yazmaq mümkün olmur. Burada isə məhz o vacibdir:
     * əməliyyat rədd edilib, deməli hesabat rəqəmi TOXUNULMAZ qalmalıdır.
     */
    private function assertRejected(callable $operation, string $expectedMessageFragment): void
    {
        try {
            $operation();
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString(
                $expectedMessageFragment,
                $exception->getMessage(),
                'İstisna atıldı, amma səbəbi gözlənilən sahəni göstərmir.',
            );

            return;
        }

        $this->fail("RuntimeException gözlənilirdi («{$expectedMessageFragment}»), amma əməliyyat uğurla keçdi.");
    }

    // =====================================================================
    // 1. DAXİL OLAN PUL — YALNIZ ÖDƏNİLMİŞ ÖDƏNİŞLƏR
    // =====================================================================

    /** Qismən ödənilmiş layihə: «Daxil olan»a YALNIZ `paid` ödəniş düşür. */
    public function test_scenario_partially_paid_project_counts_only_collected_money(): void
    {
        $this->pay(4000, 'paid');
        $this->pay(6000, 'pending', today()->addDays(10)->toDateString());
        $this->pay(2000, 'overdue', today()->subDays(5)->toDateString());
        $this->expense(1000);

        $month = $this->summary();

        // Yığılmış 4 000; gözləyən 6 000 və gecikmiş 2 000 gəlir deyil.
        $this->assertSame(4000.0, $month['received']);
        $this->assertSame(2000.0, $month['overdue']);
        $this->assertSame(3000.0, $month['net']);
    }

    // =====================================================================
    // 2. SIFIRA BÖLMƏ VƏ NULL DƏYƏRLƏR
    // =====================================================================

    /**
     * Qiyməti boş olan smeta sətri: baza NOT NULL ilə bloklayır, yəni hesabata
     * «null × qiymət» sətri düşə bilmir — bu, doğru davranışdır.
     */
    public function test_budget_line_rejects_null_prices(): void
    {
        $this->expectException(QueryException::class);

        $this->inStudio(fn () => $this->studio->project->budgetLines()->create([
            'work_type' => 'Boş sətir', 'unit' => 'ədəd', 'qty' => 3,
            'work_price' => null, 'material_price' => null, 'position' => 9,
        ]));
    }

    /** Sıfır qiymətli sətir qanunidir və cəmi tam 0.00 verir. */
    public function test_budget_line_with_zero_prices_totals_to_zero(): void
    {
        $line = $this->inStudio(fn () => $this->studio->project->budgetLines()->create([
            'work_type' => 'Sıfır qiymət', 'unit' => 'ədəd', 'qty' => 3,
            'work_price' => 0, 'material_price' => 0, 'position' => 9,
        ]));

        $this->assertSame('0.00', (string) $line->fresh()->total);
    }

    /** Komplektasiya sətrində boş endirim/ehtiyat — cəm yenə düzgündür. */
    public function test_procurement_item_with_null_discount_is_not_discounted(): void
    {
        $item = $this->inStudio(fn () => $this->studio->project->procurementItems()->create([
            'name' => 'Stol', 'qty' => 2, 'price' => 150,
            'discount_percent' => null, 'purchase_status' => 'planned',
        ]));

        // 2 × 150 = 300.00, ehtiyat 0, çatdırılma 0
        $this->assertSame('300.00', (string) $item->fresh()->total);
        $this->assertSame(300.0, $item->fresh()->totalWithDiscount());
    }

    // =====================================================================
    // 3. YUVARLAQLAŞDIRMA VƏ SÜTUN TİPLƏRİ
    // =====================================================================

    /**
     * Pul sütunları float DEYİL — hamısı `decimal(12,2)`. Bu, miqyaslı float
     * sürüşməsinin qarşısını alır; test migrasiyaların tipini bilavasitə
     * bazadan oxuyur ki, gələcəkdə kimsə float-a keçirsə dərhal qırmızı olsun.
     */
    public function test_money_columns_are_decimal_not_float(): void
    {
        $expected = [
            'invoices' => ['subtotal', 'tax', 'total', 'paid_amount'],
            'payments' => ['amount'],
            'expenses' => ['amount'],
            'purchase_orders' => ['subtotal', 'tax', 'total'],
            'budget_lines' => ['qty', 'work_price', 'material_price', 'total'],
            'procurement_items' => ['price', 'qty', 'total'],
            'projects' => ['budget_plan', 'budget_fact', 'debt'],
            'time_entries' => ['hourly_cost_snapshot'],
        ];

        foreach ($expected as $table => $columns) {
            $types = collect(DB::select("PRAGMA table_info({$table})"))
                ->mapWithKeys(fn ($c) => [$c->name => strtolower($c->type)]);

            foreach ($columns as $column) {
                $type = $types[$column] ?? '';

                // SQLite `decimal(12,2)` sütununu `numeric` kimi bildirir —
                // vacib olan tipin `real`/`float`/`double` OLMAMASIDIR.
                $this->assertTrue(
                    str_contains($type, 'decimal') || str_contains($type, 'numeric'),
                    "{$table}.{$column} pul sütunudur, tipi decimal olmalıdır, faktiki: «{$type}».",
                );

                foreach (['real', 'float', 'double'] as $floating) {
                    $this->assertStringNotContainsString(
                        $floating,
                        $type,
                        "{$table}.{$column} float tipindədir — qəpik sürüşməsi qaçılmazdır.",
                    );
                }
            }
        }
    }

    /** Klassik 0.1 + 0.2 sınağı — cəmlərdə qəpik sürüşməsi yoxdur. */
    public function test_small_amounts_do_not_drift(): void
    {
        $this->pay(0.10);
        $this->pay(0.20);
        $this->expense(0.10);
        $this->expense(0.10);
        $this->expense(0.10);

        $month = $this->summary();

        $this->assertSame(0.30, $month['received'], '0.10 + 0.20 tam 0.30 olmalıdır.');
        $this->assertSame(0.30, $month['expenses'], '3 × 0.10 tam 0.30 olmalıdır.');
        $this->assertSame(0.0, $month['net']);
    }

    // =====================================================================
    // 4. HESAB-FAKTURA (INVOICE)
    // =====================================================================

    /**
     * QA TAPINTI [CİDDİ] — `total` sahəsi `subtotal + tax` ilə HEÇ YERDƏ
     * uzlaşdırılmır.
     *
     * `PurchaseOrder::booted()` sifarişdə məhz bunu edir
     * (`total = subtotal + tax`), `Invoice` modelində isə heç bir `saving()`
     * hook yoxdur — üç sahə də sərbəst yazılan inputdur. Nəticə: debitor borc
     * kartı operatorun səhv yazdığı rəqəmi olduğu kimi göstərir.
     *
     * Gözlənilən: 1 000 + 180 = 1 180.00 ; Faktiki: 500.00
     *
     * — DÜZƏLDİLDİ (`Invoice::booted()` → `saving`).
     *
     * İnvariant artıq modeldə saxlanılır, amma tək istiqamətli deyil: hansı
     * tərəfin doğru olduğunu saxlanmada NƏYİN dirty olduğu həll edir.
     *  • `subtotal`/`tax` dəyişibsə (və ya heç nə) → `total = subtotal + tax`;
     *    yəni 1 000 + 180 yazılmış sətirdə `total` 500 QALA BİLMİR — 1 180 olur.
     *  • yalnız `total` dəyişibsə → operator sətirsiz «yekun» məbləğ yazıb,
     *    ona görə `subtotal = total − tax` geri hesablanır.
     * Hər iki iş üsulu işləyir, amma DB-də üç sahə həmişə uzlaşmış qalır və
     * debitor borc kartı artıq uzlaşmayan rəqəm göstərə bilmir.
     */
    public function test_invoice_total_is_recalculated_from_subtotal_and_tax(): void
    {
        // Üç sahə də yazılıb → komponentlər doğru sayılır, `total` onlardan qurulur.
        $invoice = $this->invoice(['subtotal' => 1000, 'tax' => 180, 'total' => 500]);

        $this->assertSame('1180.00', (string) $invoice->fresh()->total,
            'Səhv yazılmış 500 kənara atılır: 1 000 + 180 = 1 180.00.');
        $this->assertSame('1000.00', (string) $invoice->fresh()->subtotal);
        $this->assertSame('180.00', (string) $invoice->fresh()->tax);

        // Yalnız `total` yazılıb → `subtotal` ondan geri hesablanır (vergi 0).
        $lumpSum = $this->invoice(['total' => 5000]);

        $this->assertSame('5000.00', (string) $lumpSum->fresh()->total);
        $this->assertSame('5000.00', (string) $lumpSum->fresh()->subtotal,
            'Sətirsiz «yekun» fakturada subtotal = total − tax = 5 000 − 0.');

        // Yenilənmə də eyni qayda ilə işləyir: yalnız `total` dəyişdi →
        // subtotal = 2 360 − 180 = 2 180.00.
        $this->inStudio(fn () => $invoice->update(['total' => 2360]));
        $this->assertSame('2180.00', (string) $invoice->fresh()->subtotal);

        // Komponent dəyişdi → cəm yenidən qurulur: 1 000 + 180 = 1 180.00.
        $this->inStudio(fn () => $invoice->update(['subtotal' => 1000]));
        $this->assertSame('1180.00', (string) $invoice->fresh()->total);

        // Debitor borc kartı artıq yalnız uzlaşmış rəqəmləri görür:
        // 1 180 + 5 000 = 6 180.00
        $p = $this->invoiceTotals();
        $this->assertSame(6180.0, $p['receivable']);
    }

    /**
     * QA TAPINTI [ORTA] — hesab-fakturada ENDİRİM sahəsi ümumiyyətlə yoxdur.
     *
     * Sxemdə yalnız `subtotal`, `tax`, `total`, `paid_amount` var; `discount`
     * sütunu da, sətir-sətir (`invoice_items`) cədvəli də yoxdur. Yəni
     * «cəmi = sətirlərin cəmi + vergi − endirim» düsturunun iki komponenti
     * sistemdə mövcud deyil — endirim əl ilə `total`-a «yedirdilir» və
     * hesabatda izlənə bilmir.
     */
    public function test_invoice_has_no_discount_or_line_items(): void
    {
        $columns = collect(DB::select('PRAGMA table_info(invoices)'))->pluck('name');

        $this->assertNotContains('discount', $columns, 'Endirim sütunu yoxdur — düstur natamamdır.');
        $this->assertFalse(
            collect(DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name='invoice_items'"))->isNotEmpty(),
            'Hesab-faktura sətirləri cədvəli yoxdur — cəm sətirlərdən hesablana bilmir.',
        );
    }

    /** Qismən ödəniş: qalıq = total − paid_amount, kart da bunu göstərir. */
    public function test_partial_payment_leaves_the_correct_balance(): void
    {
        $this->invoice(['subtotal' => 5000, 'tax' => 0, 'total' => 5000, 'paid_amount' => 1500]);

        $p = $this->invoiceTotals();

        // 5 000 − 1 500 = 3 500.00
        $this->assertSame(3500.0, $p['receivable']);
    }

    /**
     * QA TAPINTI [CİDDİ] — ARTIQ ÖDƏNİŞ MƏNFİ DEBİTOR BORC YARADIR VƏ
     * BAŞQA FAKTURANIN BORCUNU «YEYİR».
     *
     * `portfolio()` receivable-i `SUM(total - paid_amount)` kimi yığır
     * (ProfitabilityService.php:138). `paid_amount > total` üçün nə modeldə,
     * nə formada yoxlama var (`InvoiceResource` yalnız `minValue(0)` qoyur).
     *
     * Ssenari: A fakturası 1 000, ödənilib 3 000 (səhv yazılış/artıq köçürmə);
     * B fakturası 5 000, ödənilməyib.
     * Gözlənilən debitor borc: 5 000.00 (A-nın artığı borcu bağlamır).
     * Faktiki: 3 000.00 — studiya 2 000 ₼ borcu görmür.
     *
     * — DÜZƏLDİLDİ (`Invoice::booted()` → `paid > total` üçün `RuntimeException`).
     *
     * Məbləğ SƏSSİZCƏ `total`-a KƏSİLMİR: kəsilsəydi kassaya real daxil olmuş
     * artıq pul heç yerdə qeydə alınmazdı. Operator ya rəqəmi düzəltməli,
     * ya ayrıca faktura kəsməlidir. `paid == total` sərhədi qanunidir.
     */
    public function test_overpaid_invoice_is_rejected_and_the_real_debt_stays_visible(): void
    {
        $this->invoice(['total' => 5000, 'paid_amount' => 0, 'number' => 'B']);

        $this->assertRejected(
            fn () => $this->invoice(['total' => 1000, 'paid_amount' => 3000, 'number' => 'A']),
            'Ödənilmiş məbləğ',
        );

        // Rədd edilən sətir bazaya DÜŞMÜR: yalnız B fakturası var…
        $this->assertSame(1, $this->inStudio(fn () => Invoice::count()),
            'Artıq ödənişli faktura yazılmamalıdır — bazada yalnız B qalır.');
        // …və borc tam görünür: 5 000 − 0 = 5 000.00 (əvvəl 3 000 göstərilirdi).
        $this->assertSame(5000.0, $this->invoiceTotals()['receivable']);

        // Sərhəd: tam ödəniş (`paid == total`) icazəlidir və status «Ödənilib»
        // olduğu üçün debitor borca düşmür — B-nin 5 000-i olduğu kimi qalır.
        $this->invoice(['total' => 1000, 'paid_amount' => 1000, 'number' => 'A']);

        $this->assertSame(2, $this->inStudio(fn () => Invoice::count()));
        $this->assertSame(5000.0, $this->invoiceTotals()['receivable']);
    }

    /**
     * QA TAPINTI [CİDDİ] — MƏNFİ MƏBLƏĞLİ FAKTURA MODEL SƏVİYYƏSİNDƏ QƏBUL EDİLİR.
     *
     * `Expense::booted()` mənfi məbləği bloklayır (Expense.php:41), `Invoice`
     * modelində isə belə qoruma yoxdur: `minValue(0)` yalnız Filament formasında
     * işləyir, idxal/konsol/API yolu ilə mənfi faktura yazıla bilər və birbaşa
     * debitor borcu azaldır.
     *
     * Gözlənilən: istisna (Expense kimi). Faktiki: −4 000.00 saxlanılır.
     *
     * — DÜZƏLDİLDİ (`Invoice::booted()` → mənfi sahə üçün `RuntimeException`).
     *
     * Qoruma DÖRD sahəni də əhatə edir — `total`, `tax`, `subtotal`,
     * `paid_amount` — çünki hər biri ayrı-ayrılıqda debitor borc düsturuna
     * (`SUM(total - paid_amount)`) girir. Artıq idxal, konsol və API yolu ilə
     * də mənfi sətir yazıla bilmir; borc rəqəmi toxunulmaz qalır.
     */
    public function test_a_negative_invoice_is_rejected_and_the_receivable_is_untouched(): void
    {
        $this->invoice(['total' => 5000, 'paid_amount' => 0]);

        $this->assertRejected(
            fn () => $this->invoice(['total' => -4000, 'paid_amount' => 0]),
            'Ümumi məbləğ',
        );

        // Dörd sahənin hər biri ayrıca bloklanır (cəm müsbət qalsa belə):
        $this->assertRejected(
            fn () => $this->invoice(['subtotal' => -100, 'tax' => 200]),   // total = 100 ≥ 0
            'Ara cəm',
        );
        $this->assertRejected(
            fn () => $this->invoice(['subtotal' => 1000, 'tax' => -50]),   // total = 950 ≥ 0
            'Vergi',
        );
        $this->assertRejected(
            fn () => $this->invoice(['total' => 1000, 'paid_amount' => -5]),
            'Ödənilmiş məbləğ',
        );

        // Heç bir mənfi sətir bazaya düşmədi — yalnız ilk faktura var…
        $this->assertSame(1, $this->inStudio(fn () => Invoice::count()));
        // …və debitor borc 5 000.00 olaraq qalır (əvvəl 1 000-ə enirdi).
        $this->assertSame(5000.0, $this->invoiceTotals()['receivable']);
    }

    /**
     * QA TAPINTI [CİDDİ] — STATUS AVTOMATİK DƏYİŞMİR (unpaid → partial → paid).
     *
     * `paid_amount` `total`-a bərabər olsa belə status `sent` qalır, çünki
     * `Invoice` modelində status maşını yoxdur. Nəticə iki yerdə görünür:
     * 1) faktura tam ödənilib, amma hələ də «Göndərilib» kimi siyahıdadır;
     * 2) `portfolio()` onu `unpaid` statusları siyahısında saxlayır və
     *    `total - paid_amount = 0` olduğu üçün borc cəmi düz çıxır — yəni
     *    səhv yalnız statusdadır, amma «Vaxtı keçib» kartı üçün kritikdir.
     *
     * — DÜZƏLDİLDİ (`Invoice::booted()` → status maşını).
     *
     * Qayda: `paid >= total > 0` → «Ödənilib»; `0 < paid < total` → «Qismən
     * ödənilib»; `paid == 0` və əvvəlki status Ödənilib/Qismən idisə →
     * «Göndərilib» (səhv yazılışın geri götürülməsi). İki istisna qəsdəndir:
     *  • «Vaxtı keçib» QİSMƏN ödənişdə saxlanılır — gecikmə qismən ödənişlə
     *    aradan qalxmır və «Vaxtı keçib» kartı daha kritik məlumat daşıyır;
     *    tam ödənişdə isə bağlanır, çünki borc qalmır;
     *  • `draft` və `cancelled` ödəniş axınından KƏNARDIR — qaralama hələ
     *    kəsilməyib, ləğv isə şüurlu qərardır, avtomatika onları əzmir.
     */
    public function test_invoice_status_follows_the_paid_amount(): void
    {
        $invoice = $this->invoice(['total' => 1000, 'paid_amount' => 0]);
        $this->assertSame(InvoiceStatus::Sent, $invoice->fresh()->status);

        // 400 / 1 000 → qismən
        $this->inStudio(fn () => $invoice->update(['paid_amount' => 400]));
        $this->assertSame(InvoiceStatus::PartiallyPaid, $invoice->fresh()->status);

        // 1 000 / 1 000 → tam
        $this->inStudio(fn () => $invoice->update(['paid_amount' => 1000]));
        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);

        // Ödəniş geri götürüldü → yenidən ödənilməmiş
        $this->inStudio(fn () => $invoice->update(['paid_amount' => 0]));
        $this->assertSame(InvoiceStatus::Sent, $invoice->fresh()->status);

        // «Vaxtı keçib» qismən ödənişdə qorunur, tam ödənişdə bağlanır.
        $overdue = $this->invoice([
            'total' => 2000, 'paid_amount' => 0,
            'due_date' => today()->subDays(3),
            'status' => InvoiceStatus::Overdue->value,
        ]);

        $this->inStudio(fn () => $overdue->update(['paid_amount' => 500]));
        $this->assertSame(InvoiceStatus::Overdue, $overdue->fresh()->status,
            '500/2 000 gecikməni aradan qaldırmır — status «Vaxtı keçib» qalmalıdır.');

        $this->inStudio(fn () => $overdue->update(['paid_amount' => 2000]));
        $this->assertSame(InvoiceStatus::Paid, $overdue->fresh()->status,
            'Borc qalmadı — «Vaxtı keçib» bağlanır.');

        // Qaralama və ləğv edilmiş faktura toxunulmazdır (tam ödənilsə belə).
        $draft = $this->invoice([
            'total' => 1000, 'paid_amount' => 1000,
            'status' => InvoiceStatus::Draft->value,
        ]);
        $this->assertSame(InvoiceStatus::Draft, $draft->fresh()->status);

        $cancelled = $this->invoice([
            'total' => 1000, 'paid_amount' => 1000,
            'status' => InvoiceStatus::Cancelled->value,
        ]);
        $this->assertSame(InvoiceStatus::Cancelled, $cancelled->fresh()->status);

        // Rəqəmlə nəticə: debitor borca YALNIZ birinci faktura düşür —
        // 1 000 − 0 = 1 000.00 (gecikmiş artıq «Ödənilib», qaralama və ləğv
        // isə heç vaxt sayılmır).
        $p = $this->invoiceTotals();
        $this->assertSame(1000.0, $p['receivable']);
        $this->assertSame(0.0, $p['overdue'], 'Tam ödənilmiş faktura «Gecikmiş» kartından çıxdı.');
    }

    /**
     * QA TAPINTI [ORTA] — «BU GÜN ÖDƏNİŞ TARİXİ» SUALINA İKİ FƏRQLİ CAVAB VAR — DÜZƏLDİLDİ
     * (`Invoice::isOverdue()` indi `startOfDay()->lt(today())`; FinanceQaDeepTest).
     *
     * `Invoice::isOverdue()` (Invoice.php:72) `due_date->isPast()` yazır; tarix
     * cast-ı 00:00:00 verdiyi üçün BU GÜN ödəniş tarixi olan faktura günün
     * qalan hissəsində artıq «gecikmiş» sayılır.
     * `ProfitabilityService::portfolio()` isə `whereDate('due_date','<',today())`
     * yazır (ProfitabilityService.php:144) — bu gün gecikmiş SAYILMIR.
     *
     * Gözlənilən: bir sərhəd. Faktiki: model «gecikib» deyir (true),
     * hesabat kartı 0.00 ₼ göstərir.
     */
    public function test_invoice_due_today_is_not_overdue_for_the_model_nor_for_the_report(): void
    {
        $this->travelTo(today()->setTime(14, 0));

        $invoice = $this->invoice(['total' => 2000, 'paid_amount' => 0, 'due_date' => today()]);

        // DÜZƏLDİLİB (QA2 maliyyə, 2026-10-22): model də hesabat ilə eyni sərhədi
        // işlədir — bu gün ödəniş tarixi hələ gecikmə deyil.
        $this->assertFalse($invoice->fresh()->isOverdue(), 'Model: bu gün ödəniş tarixi = hələ gecikmiş DEYİL.');

        $p = $this->invoiceTotals();
        $this->assertSame(0.0, $p['overdue'], 'Hesabat: bu gün ödəniş tarixi = gecikmiş DEYİL.');
        $this->assertSame(2000.0, $p['receivable']);
    }

    /** Dünən vaxtı çatmış faktura hər iki yerdə gecikmişdir — sərhədin o biri tərəfi. */
    public function test_invoice_due_yesterday_is_overdue_everywhere(): void
    {
        $this->invoice(['total' => 2000, 'paid_amount' => 500, 'due_date' => today()->subDay()]);

        $p = $this->invoiceTotals();

        $this->assertSame(1500.0, $p['overdue'], '2 000 − 500 = 1 500 gecikmiş qalıq.');
    }

    /** Ləğv edilmiş faktura nə borca, nə gecikməyə düşür. */
    public function test_cancelled_invoice_leaves_the_receivable(): void
    {
        $this->invoice([
            'total' => 9000, 'paid_amount' => 0,
            'due_date' => today()->subDays(30),
            'status' => InvoiceStatus::Cancelled->value,
        ]);

        $p = $this->invoiceTotals();

        $this->assertSame(0.0, $p['receivable']);
        $this->assertSame(0.0, $p['overdue']);
    }

    /**
     * QA TAPINTI [CİDDİ] — VALYUTA QARIŞIĞI: USD MƏBLƏĞ AZN KİMİ TOPLANIR.
     *
     * `invoices.currency` və `expenses.currency` sütunları var, lakin
     * `portfolio()` (ProfitabilityService.php:126-145) məzənnə nəzərə almadan
     * `SUM(total - paid_amount)` / `SUM(amount)` edir, kartlar isə nəticəni
     * «₼» ilə yazır (PortfolioFinanceStats.php:31).
     *
     * Ssenari: 1 000 AZN + 1 000 USD faktura.
     * Gözlənilən: ya çevrilmiş məbləğ, ya valyuta üzrə ayrı sətir.
     * Faktiki: 2 000.00 ₼ — 1 000 USD 1 000 ₼ kimi sayılır.
     */
    public function test_foreign_currency_amounts_are_summed_as_if_they_were_manat(): void
    {
        $this->invoice(['total' => 1000, 'paid_amount' => 0, 'currency' => 'AZN']);
        $this->invoice(['total' => 1000, 'paid_amount' => 0, 'currency' => 'USD']);
        $this->expense(100, ExpenseStatus::Approved, 'AZN');
        $this->expense(100, ExpenseStatus::Approved, 'USD');

        $p = $this->invoiceTotals();

        $this->assertSame(2000.0, $p['receivable'], '1 000 AZN + 1 000 USD = 2 000 ₼ kimi göstərilir.');
        $this->assertSame(200.0, $this->summary()['expenses'], '100 AZN + 100 USD = 200 ₼ kimi göstərilir.');
    }

    // =====================================================================
    // 5. ÖDƏNİŞLƏR
    // =====================================================================

    /**
     * QA TAPINTI [CİDDİ] — MƏNFİ/SIFIR ÖDƏNİŞ MODEL SƏVİYYƏSİNDƏ BLOKLANMIR.
     *
     * `Expense` modelində `amount <= 0` istisna verir (Expense.php:41), `Payment`
     * modelində isə belə hook yoxdur — `minValue(0.01)` yalnız
     * `PaymentsRelationManager.php:38` formasındadır. Mənfi ödəniş həm
     * rentabellik gəlirini, həm `projects.debt` rəqəmini pozur.
     *
     * Gözlənilən: istisna. Faktiki: gəlir 1 000 − 400 = 600.00 olur.
     *
     * — DÜZƏLDİLDİ (`Payment::booted()` → `amount <= 0` üçün `RuntimeException`).
     *
     * Sıfır da qəbul edilmir: məbləğsiz ödəniş sətri heç bir maliyyə hadisəsini
     * ifadə etmir, amma proqnoz səbətlərində və siyahılarda boş sətir kimi
     * görünərək rəqəmləri «şumlayır».
     */
    public function test_a_negative_payment_is_rejected_and_revenue_is_untouched(): void
    {
        $this->pay(1000);

        $this->assertRejected(fn () => $this->pay(-400), 'sıfırdan böyük olmalıdır');
        $this->assertRejected(fn () => $this->pay(0), 'sıfırdan böyük olmalıdır');

        // Gəlir toxunulmadı: 1 000.00 (əvvəl 1 000 − 400 = 600 olurdu).
        $this->assertSame(1000.0, $this->summary()['received']);

        // Bazada yalnız iki sətir var: StudioWorld-ün 500 ₼ gözləyən avansı və
        // bu testin 1 000 ₼-lıq ödənilmiş sətri. Rədd edilənlər yazılmadı.
        $this->assertSame(2, $this->inStudio(fn () => $this->studio->project->payments()->count()));
        $this->assertSame('1000.00', (string) $this->inStudio(
            fn () => $this->studio->project->payments()->where('status', 'paid')->sole()->amount
        ));
    }

    /** Ödənilmiş ödəniş «növbəti 30 gün» siyahısına DÜŞMÜR — yalnız gözlənilən pul. */
    public function test_paid_payments_are_excluded_from_the_upcoming_list(): void
    {
        $this->pay(5000, 'paid');
        $this->pay(1000, 'pending', today()->addDays(10)->toDateString());

        // StudioWorld özü 500 ₼ gözləyən avans yaradır (1 həftə sonra): 500 + 1 000
        $this->assertSame(1500.0, $this->upcoming30());
        $this->assertSame(0.0, $this->summary()['overdue'], '5 000 ₼ ödənilmiş pul gecikmiş sayılmamalıdır.');
    }

    /** Keçmiş plan tarixli gözləyən ödəniş «gecikmiş» səbətindədir. */
    public function test_past_due_pending_payment_lands_in_the_overdue_bucket(): void
    {
        $this->pay(700, 'pending', today()->subDay()->toDateString());

        $this->assertSame(700.0, $this->summary()['overdue']);
        $this->assertSame(500.0, $this->upcoming30(), 'StudioWorld-ün 500 ₼ avansı yerində qalır.');
    }

    /**
     * Ödəniş tarixi BU GÜN olan pul hələ gecikməyib — əl ilə «Gecikib» yazılsa
     * belə. 2026-10-22-dən status tarixdən çıxarılır
     * (`Payment::syncStatusWithDates()`), ona görə saxlanmada «Gözlənilir»
     * olur və hesabatla status arasında ziddiyyət qalmır.
     */
    public function test_payment_due_today_is_upcoming_and_its_status_is_corrected(): void
    {
        $payment = $this->pay(900, 'overdue', today()->toDateString());

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertSame(0.0, $this->summary()['overdue']);
        $this->assertSame(1400.0, $this->upcoming30(), '900 ₼ bu gün gözlənilir, 500 ₼ avansla birlikdə.');
    }

    /** «Növbəti 30 gün» sərhədi: 30-cu gün daxil, 31-ci gün xaric; tarixsiz ayrıca. */
    public function test_upcoming_window_boundaries(): void
    {
        $this->pay(10, 'pending', today()->addDays(30)->toDateString());
        $this->pay(20, 'pending', today()->addDays(31)->toDateString());
        $this->pay(30, 'pending', today()->addDays(60)->toDateString());
        $this->pay(40, 'pending', today()->addDays(61)->toDateString());
        $this->pay(50, 'pending', today()->addDays(90)->toDateString());
        $this->pay(60, 'pending', today()->addDays(91)->toDateString());
        $this->pay(70, 'pending', null);

        // «Növbəti 30 gün» = bu gün … +30 gün (daxil): 10 + StudioWorld-ün 500 ₼ avansı.
        $this->assertSame(510.0, $this->upcoming30());
        $this->assertSame(70.0, $this->inStudio(fn () => app(FinanceSummary::class)->undatedUnpaidTotal()), 'Tarixsiz ödəniş itməməlidir.');

        // Ödənilməmiş bütün pul: 500+10+20+30+40+50+60+70 = 780
        $unpaid = $this->inStudio(fn () => (float) FinanceSummary::unpaidPayments()->sum('amount'));
        $this->assertSame(780.0, $unpaid);
    }

    // =====================================================================
    // 6. BÜDCƏ (PLAN) vs FAKT
    // =====================================================================

    /** Smeta planı ilə faktiki ödənişin fərqi — borc düsturu. */
    public function test_project_debt_equals_approved_scope_minus_collected(): void
    {
        // StudioWorld-dəki smeta sətri: 10 × (50 + 20) = 700.00 (razılaşdırılmamış)
        $line = $this->studio->budgetLine->fresh();
        $this->assertSame('700.00', (string) $line->total);

        // Razılaşdırılmamış sətir borca DÜŞMÜR:
        $this->inStudio(fn () => app(ProjectFinanceService::class)
            ->recalculateDebt($this->project()));
        $this->assertSame('0.00', (string) $this->project()->debt);

        // Razılaşdırıldıqdan sonra borc = 700; 300 ödəniş sonra 400 qalır.
        $this->inStudio(function () use ($line) {
            $line->forceFill(['approval_status' => 'approved'])->save();
            $this->studio->project->payments()->create([
                'title' => 'Hissəvi', 'amount' => 300, 'status' => 'paid', 'paid_at' => now(),
            ]);
            app(ProjectFinanceService::class)->recalculateDebt($this->project());
        });

        $this->assertSame('400.00', (string) $this->project()->debt, '700 − 300 = 400.00');
    }

    // =====================================================================
    // 7. İXRAC (CSV)
    // =====================================================================

    /** Smeta ixracı: BOM, `;` ayırıcı, düstur qoruması, doğru cəm sətri. */
    public function test_estimate_csv_export_is_safe_and_totals_correctly(): void
    {
        $this->inStudio(function (): void {
            // Adı düstur kimi başlayan sətir — müştəriyə gedən faylda icra olunmamalıdır.
            $this->studio->project->budgetLines()->create([
                'work_type' => '=HYPERLINK("http://zerer.az","klik")',
                'unit' => 'm2', 'qty' => 2, 'work_price' => 100, 'material_price' => 50,
                'position' => 5, 'visible_to_client' => true,
            ]);
        });

        $response = $this->actingAs($this->studio->portalUser, 'customer')
            ->get(route('portal.estimate.export', $this->studio->project));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv, 'UTF-8 BOM yoxdur — Excel «ə, ğ, ş» hərflərini korlayır.');
        $this->assertStringContainsString(';Otaq;"Ölçü vahidi";Həcm;', $csv, 'Ayırıcı `;` olmalıdır.');
        $this->assertStringContainsString("'=HYPERLINK", $csv, 'Düstur xanası tək dırnaqla qorunmalıdır.');

        // Cəm: StudioWorld sətri 10 × (50+20) = 700.00 + yeni sətir 2 × (100+50) = 300.00 → 1000.00
        $lines = array_values(array_filter(explode("\n", trim($csv))));
        $this->assertStringContainsString('1000.00', end($lines), 'İxracın cəm sətri 700 + 300 = 1 000.00 olmalıdır.');
    }

    /**
     * QA TAPINTI [KİÇİK] — MƏNFİ MƏBLƏĞ İXRACDA MƏTNƏ ÇEVRİLİR.
     *
     * `Csv::cell()` (Csv.php:28) `-` ilə başlayan xananı düstur sayıb tək dırnaq
     * qoyur. Bu, təhlükəsizlik üçün doğrudur, amma mənfi pul dəyəri
     * (`-150.00`) Excel-də MƏTN kimi açılır və sütun cəmlənmir.
     * Tövsiyə: rəqəm formatlı dəyəri istisna etmək (`/^-?\d+([.,]\d+)?$/`).
     */
    public function test_a_negative_money_cell_becomes_text_in_excel(): void
    {
        $this->assertSame("'-150.00", Csv::cell('-150.00'),
            'Mənfi məbləğ mətnə çevrilir — Excel-də sütun cəmi işləmir.');
        $this->assertSame('150.00', Csv::cell('150.00'));
    }

    // =====================================================================
    // 9. OFİS XƏRCLƏRİ — STATUS FİLTRİ
    // =====================================================================

    /** Rədd edilmiş xərc «Ofis xərcləri»nə düşmür; qalan üç status düşür. */
    public function test_expense_status_filter_matches_the_documented_rule(): void
    {
        $this->expense(100, ExpenseStatus::Pending);
        $this->expense(200, ExpenseStatus::Approved);
        $this->expense(400, ExpenseStatus::Paid);
        $this->expense(800, ExpenseStatus::Rejected);

        // 100 + 200 + 400 = 700.00 ; rədd edilən 800 sayılmır
        $this->assertSame(700.0, $this->summary()['expenses']);
    }
}
