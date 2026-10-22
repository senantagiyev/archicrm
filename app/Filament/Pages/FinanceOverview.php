<?php

namespace App\Filament\Pages;

use App\Enums\AccessLevel;
use App\Enums\Domain;
use App\Filament\Resources\PaymentResource;
use App\Filament\Resources\ProjectResource;
use App\Models\Payment;
use App\Models\Project;
use App\Services\Finance\FinanceSummary;
use App\Support\AccessMatrix;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/**
 * «Maliyyə icmalı» — köhnə «Rentabellik» hesabatının yerinə (2026-10-22,
 * sahibkarın qərarı). Mühasib üçün: aylar üzrə daxil olan / gözlənilən /
 * gecikmiş ödənişlər, ofis xərcləri, xalis nəticə; layihə üzrə YALNIZ gəlir.
 * Maya dəyəri, əmək, marja YOXDUR.
 *
 * Bütün rəqəmlər `FinanceSummary`-dən gəlir — Dashboard-un «Maliyyə · Bu ay»
 * kartları ilə eyni təriflər (tərif cədvəli səhifədə də yazılıb).
 */
class FinanceOverview extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static string|\UnitEnum|null $navigationGroup = 'Maliyyə';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Maliyyə icmalı';

    protected static ?string $title = 'Maliyyə icmalı';

    protected static ?string $slug = 'maliyye-icmali';

    protected string $view = 'filament.pages.finance-overview';

    /** Seçilmiş ay, `Y-m` (URL-də `?ay=2026-10`). */
    #[Url(as: 'ay')]
    public string $month = '';

    /** @var array<string, mixed> Bir render dövründə bir dəfə hesablanır. */
    private array $memo = [];

    /**
     * Studiyanın bütün pulunu göstərir, ona görə «yalnız öz layihələri» qaydalı
     * rollar (menecer və s.) üçün bağlıdır; Ödənişlər = Tam isə sahibkarı və
     * mühasibi ayırır. Rol adından yox, matrisdən oxunur.
     */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null
            && AccessMatrix::allows($user, Domain::Payments, AccessLevel::Full)
            && ! AccessMatrix::requiresOwnProject($user);
    }

    public function mount(): void
    {
        if (! $this->isValidMonth($this->month)) {
            $this->month = now()->format('Y-m');
        }
    }

    public function updatedMonth(): void
    {
        if (! $this->isValidMonth($this->month)) {
            $this->month = now()->format('Y-m');
        }

        $this->memo = [];
    }

    public function previousMonth(): void
    {
        $this->month = $this->selectedMonth()->subMonth()->format('Y-m');
        $this->memo = [];
    }

    public function nextMonth(): void
    {
        $this->month = $this->selectedMonth()->addMonth()->format('Y-m');
        $this->memo = [];
    }

    public function selectedMonth(): CarbonImmutable
    {
        $month = $this->isValidMonth($this->month) ? $this->month : now()->format('Y-m');

        return CarbonImmutable::createFromFormat('Y-m-d H:i:s', $month.'-01 00:00:00', config('app.timezone'));
    }

    public function monthLabel(?CarbonImmutable $month = null): string
    {
        $month ??= $this->selectedMonth();

        return self::MONTHS[$month->month].' '.$month->year;
    }

    /** @return array<string, string> */
    public function monthOptions(): array
    {
        return PaymentResource::monthOptions() + [$this->selectedMonth()->format('Y-m') => $this->monthLabel()];
    }

    /** @return array{received: float, expected: float, overdue: float, expenses: float, net: float} */
    public function summary(): array
    {
        return $this->memo['summary'] ??= app(FinanceSummary::class)->forMonth($this->selectedMonth());
    }

    /** @return list<array{month: CarbonImmutable, received: float, expected: float, overdue: float, expenses: float, net: float}> */
    public function yearRows(): array
    {
        return $this->memo['year'] ??= app(FinanceSummary::class)->yearTable($this->selectedMonth()->year);
    }

    /** @return array{received: float, expected: float, overdue: float, expenses: float, net: float} */
    public function yearTotals(): array
    {
        $totals = ['received' => 0.0, 'expected' => 0.0, 'overdue' => 0.0, 'expenses' => 0.0, 'net' => 0.0];

        foreach ($this->yearRows() as $row) {
            foreach ($totals as $key => $value) {
                $totals[$key] = round($value + $row[$key], 2);
            }
        }

        return $totals;
    }

    public function undatedUnpaid(): float
    {
        return $this->memo['undated'] ??= app(FinanceSummary::class)->undatedUnpaidTotal();
    }

    /** @return Collection<int, Payment> */
    public function overduePayments(): Collection
    {
        return $this->memo['overdue'] ??= FinanceSummary::overdueQuery()
            ->with('project.client')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();
    }

    /** @return Collection<int, Payment> */
    public function upcomingPayments(): Collection
    {
        return $this->memo['upcoming'] ??= FinanceSummary::upcomingQuery(30)
            ->with('project.client')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();
    }

    /** @return list<array{project: Project, contract: float|null, received: float, balance: float|null, expected: float, overdue: float, debt: float}> */
    public function projectIncome(): array
    {
        return $this->memo['projects'] ??= app(FinanceSummary::class)->projectIncome();
    }

    /**
     * Cədvəlin «Cəmi» sətri. Borc sütununda yalnız MÜSBƏT borclar toplanır —
     * bir müştərinin avansı başqa müştərinin borcunu «yeməsin» (OwnerStats
     * widget-i ilə eyni qayda); avanslar ayrıca göstərilir.
     *
     * @return array{contract: float, received: float, expected: float, overdue: float, debt: float, advance: float}
     */
    public function projectIncomeTotals(): array
    {
        $totals = ['contract' => 0.0, 'received' => 0.0, 'expected' => 0.0, 'overdue' => 0.0, 'debt' => 0.0, 'advance' => 0.0];

        foreach ($this->projectIncome() as $row) {
            $totals['contract'] = round($totals['contract'] + (float) ($row['contract'] ?? 0), 2);
            $totals['received'] = round($totals['received'] + $row['received'], 2);
            $totals['expected'] = round($totals['expected'] + $row['expected'], 2);
            $totals['overdue'] = round($totals['overdue'] + $row['overdue'], 2);
            $totals['debt'] = round($totals['debt'] + max($row['debt'], 0.0), 2);
            $totals['advance'] = round($totals['advance'] + max(-$row['debt'], 0.0), 2);
        }

        return $totals;
    }

    public function paymentUrl(Payment $payment): ?string
    {
        return auth()->user()?->can('update', $payment)
            ? PaymentResource::getUrl('edit', ['record' => $payment])
            : null;
    }

    public function projectUrl(?int $projectId): ?string
    {
        return $projectId ? ProjectResource::getUrl('edit', ['record' => $projectId]) : null;
    }

    public function overduePaymentsUrl(): string
    {
        return PaymentResource::getUrl('index', ['tab' => 'overdue']);
    }

    /** Dashboard və Ödənişlər cədvəli ilə eyni format («12 500 ₼») — `Money::format()`. */
    public static function money(?float $value): string
    {
        return $value === null ? '—' : Money::format($value);
    }

    private function isValidMonth(?string $month): bool
    {
        return is_string($month)
            && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1
            && (int) substr($month, 0, 4) >= 2000
            && (int) substr($month, 0, 4) <= 2100;
    }

    private const MONTHS = ['', 'Yanvar', 'Fevral', 'Mart', 'Aprel', 'May', 'İyun', 'İyul', 'Avqust', 'Sentyabr', 'Oktyabr', 'Noyabr', 'Dekabr'];
}
