<?php

namespace App\Services\Finance;

use App\Enums\ExpenseStatus;
use App\Enums\PaymentStatus;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Maliyyə rəqəmlərinin YEGANƏ mənbəyi — Dashboard («Maliyyə · Bu ay») və
 * «Maliyyə icmalı» səhifəsi eyni tərifləri buradan alır
 * (docs/tasklar-2026-10-22.md, «Maliyyə rəqəmlərinin tərifi»).
 *
 * | Göstərici | Tərif |
 * |---|---|
 * | received | `paid_at` həmin ayda olan ödənilmiş ödənişlər |
 * | expected | ödənilməmiş, `due_date` həmin ayda VƏ bu gün/gələcəkdə olan ödənişlər |
 * | overdue  | ödənilməmiş, `due_date` keçmiş ödənişlər — ay məhdudiyyəti YOXDUR |
 * | expenses | həmin ayın ofis xərcləri (tarixi həmin ayda, rədd edilənlər xaric) |
 * | net      | received − expenses |
 *
 * Qaydalar:
 *  - «Ödənilməmiş» `status != paid` deməkdir. «Gecikib» statusu gecə işləyən
 *    `payments:mark-overdue` əmrindən asılıdır, ona görə gecikmə STATUSDAN yox,
 *    TARİXDƏN hesablanır — əmr hələ işləməyibsə də rəqəm düzgündür.
 *  - Ay tarixin ÖZ il/ay dəyəridir (saat qurşağı çevrilmir), sərhədlər tətbiqin
 *    saat qurşağında (`app.timezone`, Asia/Baku) qurulur: 31-i 23:59-da ödənilən
 *    pul həmin aya düşür, növbəti aya yox.
 *  - Silinmiş layihənin ödənişləri sayılmır (pul gözlənilmir/gəlmir).
 *  - `due_date`-i olmayan ödənilməmiş ödəniş nə «gözlənilən», nə «gecikmiş»
 *    sayılır — `undatedUnpaidTotal()` onu ayrıca göstərir ki, itməsin.
 */
class FinanceSummary
{
    /**
     * @return array{received: float, expected: float, overdue: float, expenses: float, net: float}
     */
    public function forMonth(CarbonInterface $month): array
    {
        [$start, $end] = self::monthBounds($month);

        $received = $this->receivedBetween($start, $end);
        $expenses = $this->expensesBetween($start, $end);

        return [
            'received' => $received,
            'expected' => $this->expectedBetween($start, $end),
            'overdue' => $this->overdueTotal(),
            'expenses' => $expenses,
            'net' => round($received - $expenses, 2),
        ];
    }

    /**
     * İlin 12 ayı üzrə cədvəl. `overdue` sütunu burada «son ödəniş tarixi
     * HƏMİN AYDA olub, hələ də ödənilməmiş» məbləğdir — sütunun cəmi
     * `forMonth()['overdue']`-in həmin ilə düşən hissəsinə bərabərdir
     * (hər sətirdə eyni ümumi borcu təkrarlamaq mənasız olardı).
     *
     * @return list<array{month: CarbonImmutable, received: float, expected: float, overdue: float, expenses: float, net: float}>
     */
    public function yearTable(int $year): array
    {
        $rows = [];

        for ($m = 1; $m <= 12; $m++) {
            [$start, $end] = self::monthBounds(CarbonImmutable::create($year, $m, 1, 0, 0, 0, self::tz()));

            $received = $this->receivedBetween($start, $end);
            $expenses = $this->expensesBetween($start, $end);

            $rows[] = [
                'month' => $start,
                'received' => $received,
                'expected' => $this->expectedBetween($start, $end),
                'overdue' => $this->overdueDueBetween($start, $end),
                'expenses' => $expenses,
                'net' => round($received - $expenses, 2),
            ];
        }

        return $rows;
    }

    /** Ödənilmiş: status = paid VƏ `paid_at` [start, end] aralığında. */
    public function receivedBetween(CarbonInterface $start, CarbonInterface $end): float
    {
        return self::sum(
            self::livePayments()
                ->where('status', PaymentStatus::Paid->value)
                ->where('paid_at', '>=', $start->format('Y-m-d H:i:s'))
                ->where('paid_at', '<=', $end->format('Y-m-d H:i:s')),
            'amount'
        );
    }

    /** Gözlənilən: ödənilməmiş, `due_date` aralıqda və bu gündən əvvəl deyil. */
    public function expectedBetween(CarbonInterface $start, CarbonInterface $end): float
    {
        $from = max($start->toDateString(), self::today()->toDateString());
        $to = $end->toDateString();

        if ($from > $to) {
            return 0.0; // keçmiş ay: orada «gözlənilən» yoxdur — ya ödənilib, ya gecikib
        }

        return self::sum(
            self::unpaidPayments()
                ->whereDate('due_date', '>=', $from)
                ->whereDate('due_date', '<=', $to),
            'amount'
        );
    }

    /** Bütün gecikmiş borc (ay məhdudiyyəti yoxdur). */
    public function overdueTotal(): float
    {
        return self::sum(self::overdueQuery(), 'amount');
    }

    /** Gecikmiş borcun son ödəniş tarixi [start, end] aralığına düşən hissəsi. */
    public function overdueDueBetween(CarbonInterface $start, CarbonInterface $end): float
    {
        return self::sum(
            self::overdueQuery()
                ->whereDate('due_date', '>=', $start->toDateString())
                ->whereDate('due_date', '<=', $end->toDateString()),
            'amount'
        );
    }

    /** Ofis xərcləri: tarixi aralıqda, rədd edilənlər və silinənlər xaric. */
    public function expensesBetween(CarbonInterface $start, CarbonInterface $end): float
    {
        return self::sum(
            Expense::query()
                ->whereIn('status', ExpenseStatus::costBearing())
                ->whereDate('date', '>=', $start->toDateString())
                ->whereDate('date', '<=', $end->toDateString()),
            'amount'
        );
    }

    /** Tarixi yazılmamış ödənilməmiş ödənişlər — heç bir sütuna düşmür. */
    public function undatedUnpaidTotal(): float
    {
        return self::sum(self::unpaidPayments()->whereNull('due_date'), 'amount');
    }

    /**
     * Layihə üzrə gəlir (maya dəyəri/marja YOXDUR — sahibkarın qərarı):
     *  - contract — layihənin «Büdcə (plan)» məbləği (müqavilə dəyəri); boşdursa `null`;
     *  - received — ödənilmiş ödənişlərin cəmi (bütün dövr);
     *  - balance  — contract − received; müqavilə məbləği yoxdursa `null`;
     *  - expected — ödənilməmiş, gecikməmiş (tarixi bu gün/gələcəkdə və ya yoxdur);
     *  - overdue  — ödənilməmiş, tarixi keçmiş;
     *  - debt     — müştərinin borcu, `projects.debt` (ProjectFinanceService):
     *               razılaşdırılmış smeta + razılaşdırılmış komplektasiya −
     *               ödənilmiş ödənişlər. Portalda müştərinin gördüyü «Qalıq borc»
     *               MƏHZ budur; mənfi = müştəri qabaqcadan ödəyib (avans).
     * `expected` + `overdue` = layihənin bütün ödənilməmiş qrafiki (ikiqat sayılmır).
     * Ödənişi, plan büdcəsi və ya borcu (avansı) olan, silinməmiş layihələr —
     * əvvəl yalnız ödənişi/büdcəsi olanlar idi və razılaşdırılmış smetası olan,
     * hələ ödəniş qrafiki qurulmamış layihənin borcu cədvəldə görünmürdü.
     *
     * @return list<array{project: Project, contract: float|null, received: float, balance: float|null, expected: float, overdue: float, debt: float}>
     */
    public function projectIncome(): array
    {
        $today = self::today()->toDateString();

        $sums = self::livePayments()
            ->selectRaw('project_id')
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN amount ELSE 0 END), 0) AS received', [PaymentStatus::Paid->value])
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN status <> ? AND (due_date IS NULL OR DATE(due_date) >= ?) THEN amount ELSE 0 END), 0) AS expected',
                [PaymentStatus::Paid->value, $today]
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN status <> ? AND due_date IS NOT NULL AND DATE(due_date) < ? THEN amount ELSE 0 END), 0) AS overdue',
                [PaymentStatus::Paid->value, $today]
            )
            ->groupBy('project_id')
            ->get()
            ->keyBy('project_id');

        return Project::query()
            ->with('client')
            ->where(fn (Builder $query) => $query
                ->whereIn('id', $sums->keys()->all())
                ->orWhere('budget_plan', '>', 0)
                ->orWhere('debt', '!=', 0))
            ->orderBy('name')
            ->get()
            ->map(function (Project $project) use ($sums): array {
                $row = $sums->get($project->id);
                $received = round((float) ($row->received ?? 0), 2);
                $contract = (float) $project->budget_plan > 0 ? round((float) $project->budget_plan, 2) : null;

                return [
                    'project' => $project,
                    'contract' => $contract,
                    'received' => $received,
                    'balance' => $contract !== null ? round($contract - $received, 2) : null,
                    'expected' => round((float) ($row->expected ?? 0), 2),
                    'overdue' => round((float) ($row->overdue ?? 0), 2),
                    'debt' => round((float) $project->debt, 2),
                ];
            })
            ->values()
            ->all();
    }

    /** @return Builder<Payment> */
    public static function overdueQuery(): Builder
    {
        return self::unpaidPayments()
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', self::today()->toDateString());
    }

    /** @return Builder<Payment> Ödənilməmiş, `due_date` bu gündən sonrakı $days gün ərzində. */
    public static function upcomingQuery(int $days = 30): Builder
    {
        return self::unpaidPayments()
            ->whereDate('due_date', '>=', self::today()->toDateString())
            ->whereDate('due_date', '<=', self::today()->addDays($days)->toDateString());
    }

    /** @return Builder<Payment> */
    public static function unpaidPayments(): Builder
    {
        return self::livePayments()->where('status', '!=', PaymentStatus::Paid->value);
    }

    /** @return Builder<Payment> Silinmiş layihələrin ödənişləri xaric. */
    public static function livePayments(): Builder
    {
        return Payment::query()->whereHas('project');
    }

    /**
     * Ayın ilk anı və son anı, tətbiqin saat qurşağında. Ay verilən tarixin
     * öz il/ay dəyərindən götürülür.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function monthBounds(CarbonInterface $month): array
    {
        $start = CarbonImmutable::create($month->year, $month->month, 1, 0, 0, 0, self::tz());

        return [$start, $start->endOfMonth()];
    }

    private static function today(): CarbonImmutable
    {
        return CarbonImmutable::today(self::tz());
    }

    private static function tz(): string
    {
        return (string) config('app.timezone');
    }

    private static function sum(Builder $query, string $column): float
    {
        return round((float) $query->sum($column), 2);
    }
}
