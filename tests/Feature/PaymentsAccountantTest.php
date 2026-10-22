<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Filament\Resources\PaymentResource\Pages\EditPayment;
use App\Filament\Resources\PaymentResource\Pages\ListPayments;
use App\Models\User;
use App\Support\AccessMatrix;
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
 * «Ödənişlər» — mühasibin iş ekranı (sahibkarın 12-ci bəndi): «Ödənildi»
 * əməliyyatı, statusun tarixdən bərpası, süzgəclər, cəmlər və borc.
 * «Bu gün» 2026-10-15 (Asia/Baku).
 */
class PaymentsAccountantTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $studio;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-10-15 10:00:00', 'Asia/Baku'));
        Notification::fake();

        $this->studio = StudioWorld::make('payacc');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        AccessMatrix::flushCache();

        parent::tearDown();
    }

    public function test_mark_paid_asks_date_and_method_and_updates_debt(): void
    {
        $this->asStaff('accountant');
        $payment = $this->studio->payment;
        $debtBefore = (float) $this->studio->project->fresh()->debt;

        Livewire::test(ListPayments::class)
            ->callTableAction('markPaid', $payment, data: ['paid_at' => '2026-10-10', 'method' => 'cash'])
            ->assertHasNoTableActionErrors();

        $payment->refresh();
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertSame('2026-10-10 00:00:00', $payment->paid_at->format('Y-m-d H:i:s'));
        $this->assertSame('cash', $payment->method);
        $this->assertSame(round($debtBefore - 500, 2), (float) $this->studio->project->fresh()->debt);
    }

    public function test_mark_paid_requires_a_date_that_is_not_in_the_future(): void
    {
        $this->asStaff('accountant');

        Livewire::test(ListPayments::class)
            ->callTableAction('markPaid', $this->studio->payment, data: ['paid_at' => '2026-10-16', 'method' => 'bank'])
            ->assertHasTableActionErrors(['paid_at']);

        Livewire::test(ListPayments::class)
            ->callTableAction('markPaid', $this->studio->payment, data: ['paid_at' => '2026-10-15', 'method' => null])
            ->assertHasTableActionErrors(['method']);

        $this->assertSame(PaymentStatus::Pending, $this->studio->payment->fresh()->status);
    }

    public function test_mark_paid_is_hidden_from_roles_without_full_payments_access(): void
    {
        $this->asStaff('project_manager'); // Ödənişlər = Baxış, öz layihəsi

        Livewire::test(ListPayments::class)
            ->assertCanSeeTableRecords([$this->studio->payment])
            ->assertTableActionHidden('markPaid', $this->studio->payment);
    }

    public function test_overdue_status_follows_the_due_date_in_both_directions(): void
    {
        $payment = $this->inStudio(fn () => $this->studio->project->payments()->create([
            'title' => 'Mərhələ 2', 'amount' => 800, 'due_date' => '2026-10-01', 'status' => 'pending',
        ]));
        $this->assertSame(PaymentStatus::Overdue, $payment->fresh()->status);

        // Tarix gələcəyə keçirildi — status geri qayıtmalıdır (əvvəl «Gecikib» qalırdı).
        $this->inStudio(fn () => $payment->update(['due_date' => '2026-11-01']));
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);

        // Tarix silindi — gecikmə yoxdur.
        $this->inStudio(fn () => $payment->fresh()->update(['due_date' => null, 'status' => PaymentStatus::Overdue]));
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
    }

    public function test_paid_status_always_has_a_paid_at_and_unpaying_clears_it(): void
    {
        $payment = $this->studio->payment;

        $this->inStudio(fn () => $payment->update(['status' => PaymentStatus::Paid]));
        $this->assertNotNull($payment->fresh()->paid_at);

        $this->asStaff('accountant');
        $this->inStudio(fn () => $payment->fresh()->update(['due_date' => '2026-10-01']));

        Livewire::test(ListPayments::class)
            ->callTableAction('markUnpaid', $payment->fresh())
            ->assertHasNoTableActionErrors();

        $payment->refresh();
        $this->assertNull($payment->paid_at);
        $this->assertSame(PaymentStatus::Overdue, $payment->status);
    }

    public function test_edit_form_maps_overdue_to_unpaid_and_saves_without_validation_errors(): void
    {
        $payment = $this->inStudio(fn () => $this->studio->project->payments()->create([
            'title' => 'Gecikən', 'amount' => 100, 'due_date' => '2026-10-01',
        ]));
        $this->asStaff('accountant');

        Livewire::test(EditPayment::class, ['record' => $payment->getRouteKey()])
            ->assertSchemaStateSet(['status' => PaymentStatus::Pending->value])
            ->fillForm(['due_date' => '2026-12-01'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
    }

    public function test_status_filter_and_tabs_use_the_date_based_status(): void
    {
        $overdue = $this->inStudio(fn () => $this->studio->project->payments()->create(['title' => 'G', 'amount' => 100, 'due_date' => '2026-10-01']));
        // Gecə əmri işləməyib: saxlanmış status köhnədir.
        DB::table('payments')->where('id', $overdue->id)->update(['status' => 'pending']);
        $paid = $this->inStudio(fn () => $this->studio->project->payments()->create(['title' => 'Ö', 'amount' => 200, 'status' => 'paid', 'paid_at' => '2026-10-02 10:00:00']));

        $this->asStaff('accountant');

        Livewire::test(ListPayments::class)
            ->filterTable('state', PaymentStatus::Overdue->value)
            ->assertCanSeeTableRecords([$overdue])
            ->assertCanNotSeeTableRecords([$paid, $this->studio->payment]);

        Livewire::test(ListPayments::class)
            ->set('activeTab', PaymentStatus::Pending->value)
            ->assertCanSeeTableRecords([$this->studio->payment])
            ->assertCanNotSeeTableRecords([$overdue, $paid]);
    }

    public function test_client_and_month_filters(): void
    {
        $other = $this->inStudio(fn () => $this->studio->otherProject->payments()->create(['title' => 'Digər', 'amount' => 50, 'due_date' => '2026-12-05']));
        $paidInSeptember = $this->inStudio(fn () => $this->studio->project->payments()->create([
            'title' => 'Sentyabr', 'amount' => 70, 'due_date' => '2026-10-20', 'status' => 'paid', 'paid_at' => '2026-09-30 18:00:00',
        ]));

        $this->asStaff('accountant');

        Livewire::test(ListPayments::class)
            ->filterTable('client', $this->studio->secondClient->id)
            ->assertCanSeeTableRecords([$other])
            ->assertCanNotSeeTableRecords([$this->studio->payment]);

        Livewire::test(ListPayments::class)
            ->filterTable('month', ['month' => '2026-09', 'basis' => 'paid'])
            ->assertCanSeeTableRecords([$paidInSeptember])
            ->assertCanNotSeeTableRecords([$this->studio->payment, $other]);

        Livewire::test(ListPayments::class)
            ->filterTable('month', ['month' => '2026-12', 'basis' => 'due'])
            ->assertCanSeeTableRecords([$other])
            ->assertCanNotSeeTableRecords([$this->studio->payment, $paidInSeptember]);
    }

    public function test_footer_totals_partition_by_status_without_double_counting(): void
    {
        // Mövcud: 500 gözlənilir (StudioWorld). Əlavə: 300 gecikib, 200 ödənilib, 40 tarixsiz.
        $this->inStudio(function (): void {
            $this->studio->project->payments()->create(['title' => 'G', 'amount' => 300, 'due_date' => '2026-10-01']);
            $this->studio->project->payments()->create(['title' => 'Ö', 'amount' => 200, 'status' => 'paid', 'paid_at' => '2026-10-02 10:00:00', 'due_date' => '2026-09-01']);
            $this->studio->project->payments()->create(['title' => 'T', 'amount' => 40]);
        });

        $this->asStaff('accountant');

        Livewire::test(ListPayments::class)
            ->assertTableColumnSummarySet('amount', 'total', 1040)
            ->assertTableColumnSummarySet('amount', 'paid', 200)
            ->assertTableColumnSummarySet('amount', 'pending', 540)
            ->assertTableColumnSummarySet('amount', 'overdue', 300);
    }

    public function test_project_manager_only_sees_payments_of_own_projects(): void
    {
        $foreign = $this->inStudio(fn () => $this->studio->otherProject->payments()->create(['title' => 'Yad', 'amount' => 10, 'due_date' => '2026-11-01']));

        $this->asStaff('project_manager');

        Livewire::test(ListPayments::class)
            ->assertCanSeeTableRecords([$this->studio->payment])
            ->assertCanNotSeeTableRecords([$foreign]);
    }

    public function test_moving_a_payment_to_another_project_recalculates_both_debts(): void
    {
        $this->inStudio(fn () => $this->studio->payment->update(['status' => PaymentStatus::Paid, 'paid_at' => '2026-10-05 10:00:00']));
        $projectDebt = (float) $this->studio->project->fresh()->debt;
        $otherDebt = (float) $this->studio->otherProject->fresh()->debt;

        $this->asStaff('accountant');

        Livewire::test(EditPayment::class, ['record' => $this->studio->payment->getRouteKey()])
            ->fillForm(['project_id' => $this->studio->otherProject->id])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(round($projectDebt + 500, 2), (float) $this->studio->project->fresh()->debt);
        $this->assertSame(round($otherDebt - 500, 2), (float) $this->studio->otherProject->fresh()->debt);
    }

    public function test_nightly_command_marks_overdue_and_recovers_stale_overdue(): void
    {
        $late = $this->inStudio(fn () => $this->studio->project->payments()->create(['title' => 'Late', 'amount' => 10, 'due_date' => '2026-10-20']));
        $stale = $this->inStudio(fn () => $this->studio->project->payments()->create(['title' => 'Stale', 'amount' => 20, 'due_date' => '2026-10-25']));
        DB::table('payments')->where('id', $late->id)->update(['due_date' => '2026-10-10', 'status' => 'pending']);
        DB::table('payments')->where('id', $stale->id)->update(['status' => 'overdue']);

        $this->artisan('payments:mark-overdue')->assertSuccessful();

        $this->assertSame(PaymentStatus::Overdue, $late->fresh()->status);
        $this->assertSame(PaymentStatus::Pending, $stale->fresh()->status);
    }

    public function test_excel_export_downloads_the_filtered_list(): void
    {
        $this->asStaff('accountant');

        Livewire::test(ListPayments::class)
            ->callAction('exportExcel')
            ->assertFileDownloaded('odenisler-2026-10-15.xlsx');
    }

    private function inStudio(callable $callback): mixed
    {
        return value($callback);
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
