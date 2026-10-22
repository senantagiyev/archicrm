<?php

namespace Tests\Feature\Fix;

use App\Filament\Resources\AutomationRuleResource\Pages\ListAutomationRules;
use App\Models\AutomationRule;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Notifications\TaskOverdue;
use App\Services\Automation\AutomationEngine;
use App\Support\AccessMatrix;
use Filament\Facades\Filament;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use RuntimeException;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * QA tapıntılarının DÜZƏLİŞ (regresiya) testləri — vaxt uçotu, satınalma və
 * avtomatlaşdırma. Hər test bir tapıntıya uyğundur və düzəliş geri qaytarılsa
 * qırmızı olur.
 */
class TimeProcurementAutomationFixTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $alfa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alfa = StudioWorld::make('alpha');
    }

    protected function tearDown(): void
    {
        AccessMatrix::flushCache();

        parent::tearDown();
    }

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

    // =====================================================================
    // 1. [CİDDİ] Üst-üstə düşən vaxt intervalları
    // =====================================================================

    /**
     * Eyni işçinin 09:00–13:00 və 10:00–12:00 qeydləri birlikdə 360 dəqiqə
     * verirdi (real iş 4 saat) və bu rəqəm rentabellik hesabatına maya dəyəri
     * kimi düşürdü. İndi ikinci qeyd bloklanır.
     */
    public function test_overlapping_time_entries_for_the_same_user_are_blocked(): void
    {
        $designer = $this->alfa->user('designer');
        $designer->forceFill(['hourly_internal_cost' => 10])->save();

        $this->inStudio($this->alfa, fn () => TimeEntry::create([
            'user_id' => $designer->id, 'project_id' => $this->alfa->project->id,
            'started_at' => now()->setTime(9, 0), 'ended_at' => now()->setTime(13, 0),
        ]));

        // Kəsişmə BAŞQA layihədə də bloklanmalıdır — işçi eyni saatda iki yerdə ola bilməz.
        try {
            $this->inStudio($this->alfa, fn () => TimeEntry::create([
                'user_id' => $designer->id, 'project_id' => $this->alfa->otherProject->id,
                'started_at' => now()->setTime(10, 0), 'ended_at' => now()->setTime(12, 0),
            ]));
            $this->fail('Üst-üstə düşən vaxt qeydi saxlanıldı.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('üst-üstə', $e->getMessage());
        }

        $total = $this->inStudio($this->alfa, fn () => TimeEntry::where('user_id', $designer->id)->sum('duration_minutes'));
        $this->assertSame(240, (int) $total, 'Yalnız real 4 saat qalmalıdır.');
    }

    /** Bitişik intervallar (13:00-da bitən + 13:00-da başlayan) kəsişmə deyil — iş günü bloklanmamalıdır. */
    public function test_adjacent_and_other_users_time_entries_are_still_allowed(): void
    {
        $designer = $this->alfa->user('designer');
        $visualizer = $this->alfa->user('visualizer');

        $this->inStudio($this->alfa, fn () => TimeEntry::create([
            'user_id' => $designer->id, 'project_id' => $this->alfa->project->id,
            'started_at' => now()->setTime(9, 0), 'ended_at' => now()->setTime(13, 0),
        ]));
        $this->inStudio($this->alfa, fn () => TimeEntry::create([
            'user_id' => $designer->id, 'project_id' => $this->alfa->project->id,
            'started_at' => now()->setTime(13, 0), 'ended_at' => now()->setTime(15, 0),
        ]));
        // Başqa işçinin eyni saatları — heç bir əlaqəsi yoxdur.
        $this->inStudio($this->alfa, fn () => TimeEntry::create([
            'user_id' => $visualizer->id, 'project_id' => $this->alfa->project->id,
            'started_at' => now()->setTime(10, 0), 'ended_at' => now()->setTime(12, 0),
        ]));

        $this->assertSame(3, $this->inStudio($this->alfa, fn () => TimeEntry::count()));
        $this->assertSame(
            360,
            (int) $this->inStudio($this->alfa, fn () => TimeEntry::where('user_id', $designer->id)->sum('duration_minutes')),
        );
    }

    /** Yalnız `duration_minutes` ilə gələn qeydlərin vaxt oxu yoxdur — kəsişmə yoxlaması onlara toxunmur. */
    public function test_duration_only_entries_are_never_treated_as_overlapping(): void
    {
        $designer = $this->alfa->user('designer');

        $this->inStudio($this->alfa, function () use ($designer) {
            TimeEntry::create(['user_id' => $designer->id, 'project_id' => $this->alfa->project->id, 'duration_minutes' => 120]);
            TimeEntry::create(['user_id' => $designer->id, 'project_id' => $this->alfa->project->id, 'duration_minutes' => 60]);
        });

        $this->assertSame(180, (int) $this->inStudio($this->alfa, fn () => TimeEntry::sum('duration_minutes')));
    }

    /** Öz qeydini yenidən saxlamaq (`whereKeyNot`) özü ilə kəsişmə saymır; ancaq başqasının üstünə köçürmək olmaz. */
    public function test_editing_a_time_entry_does_not_clash_with_itself_but_clashes_with_others(): void
    {
        $designer = $this->alfa->user('designer');

        $first = $this->inStudio($this->alfa, fn () => TimeEntry::create([
            'user_id' => $designer->id, 'project_id' => $this->alfa->project->id,
            'started_at' => now()->setTime(9, 0), 'ended_at' => now()->setTime(11, 0),
        ]));
        $second = $this->inStudio($this->alfa, fn () => TimeEntry::create([
            'user_id' => $designer->id, 'project_id' => $this->alfa->project->id,
            'started_at' => now()->setTime(14, 0), 'ended_at' => now()->setTime(16, 0),
        ]));

        // Öz-özünə toxunmur.
        $this->inStudio($this->alfa, fn () => $first->update(['comment' => 'Qeyd']));
        $this->assertSame(120, $first->fresh()->duration_minutes);

        // İkincini birincinin üstünə çəkmək bloklanır.
        $this->expectException(RuntimeException::class);
        $this->inStudio($this->alfa, fn () => $second->update([
            'started_at' => now()->setTime(10, 0), 'ended_at' => now()->setTime(12, 0),
        ]));
    }

    // =====================================================================
    // 3. [ORTA] Tərs interval
    // =====================================================================

    /** 18:00 → 17:55 intervalına yazılmış `duration_minutes = 600` olduğu kimi qalırdı. */
    public function test_reversed_interval_is_rejected_instead_of_keeping_the_typed_duration(): void
    {
        try {
            $this->inStudio($this->alfa, fn () => TimeEntry::create([
                'user_id' => $this->alfa->user('designer')->id,
                'project_id' => $this->alfa->project->id,
                'started_at' => now()->setTime(18, 0),
                'ended_at' => now()->setTime(17, 55),
                'duration_minutes' => 600,
            ]));
            $this->fail('Tərs interval saxlanıldı.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('başlanğıcdan sonra', $e->getMessage());
        }

        $this->assertSame(0, $this->inStudio($this->alfa, fn () => TimeEntry::count()));
    }

    /** Sıfır uzunluqlu interval da eyni yolla saxta müddət saxlayırdı. */
    public function test_zero_length_interval_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);

        $this->inStudio($this->alfa, fn () => TimeEntry::create([
            'user_id' => $this->alfa->user('designer')->id,
            'project_id' => $this->alfa->project->id,
            'started_at' => now()->setTime(12, 0),
            'ended_at' => now()->setTime(12, 0),
            'duration_minutes' => 480,
        ]));
    }

    // =====================================================================
    // 5. Avtomatlaşdırma açarı — bir qayda, bir sətir
    // =====================================================================

    /**
     * Panelin ƏSL ToggleColumn yolu: sahibkar qaydanı söndürür — sətrin özü
     * dəyişir, dublikat yaranmır və mühərrik dərhal yeni dəyəri oxuyur.
     */
    public function test_the_toggle_switches_the_rule_itself(): void
    {
        $rule = new AutomationRule;
        $rule->forceFill([
            'code' => 'rule-9', 'name' => 'Gecikmiş tapşırıq',
            'trigger' => 'task.overdue', 'priority' => 'medium', 'enabled' => true,
        ])->save();

        $this->asStaff($this->alfa, 'owner');

        Livewire::test(ListAutomationRules::class)
            ->assertOk()
            ->call('updateTableColumnState', 'enabled', (string) $rule->getKey(), false);

        $this->assertSame(1, AutomationRule::query()->where('code', 'rule-9')->count(), 'Dublikat sətir yarandı.');
        $this->assertFalse((bool) $rule->fresh()->enabled);
        $this->assertFalse((new AutomationEngine)->isEnabled('rule-9'));
    }

    /** Eyni kodlu ikinci sətir bazada mümkün deyil (`automation_rules.code` unikaldır). */
    public function test_a_rule_code_is_unique(): void
    {
        $attributes = ['code' => 'rule-9', 'name' => 'x', 'trigger' => 't', 'priority' => 'medium', 'enabled' => true];
        (new AutomationRule)->forceFill($attributes)->save();

        $this->expectException(UniqueConstraintViolationException::class);
        (new AutomationRule)->forceFill($attributes)->save();
    }

    // =====================================================================
    // 6. `tasks:notify-deadlines` qaydanın açarına tabedir
    // =====================================================================

    public function test_deadline_command_notifies_while_the_rule_is_on(): void
    {
        (new AutomationRule)->forceFill([
            'code' => 'rule-9', 'name' => 'Gecikmiş tapşırıq',
            'trigger' => 'task.overdue', 'priority' => 'medium', 'enabled' => true,
        ])->save();

        Task::query()->whereKey($this->alfa->task->id)->update(['deadline' => now()->subDay()->toDateString()]);

        Notification::fake();

        $this->artisan('tasks:notify-deadlines')->assertSuccessful();

        Notification::assertSentTo($this->alfa->user('designer'), TaskOverdue::class);
    }

    public function test_deadline_command_stays_silent_when_the_rule_is_off(): void
    {
        (new AutomationRule)->forceFill([
            'code' => 'rule-9', 'name' => 'Gecikmiş tapşırıq',
            'trigger' => 'task.overdue', 'priority' => 'medium', 'enabled' => false,
        ])->save();

        Task::query()->whereKey($this->alfa->task->id)->update(['deadline' => now()->subDay()->toDateString()]);

        Notification::fake();

        $this->artisan('tasks:notify-deadlines')->assertSuccessful();

        Notification::assertNothingSentTo($this->alfa->user('designer'));
    }
}
