<?php

namespace Tests\Feature;

use App\Enums\Domain;
use App\Support\Studios\LegacyStudios;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\LegacyStudioState;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * `2026_10_22_500000_remove_multi_tenancy`: studiyaların tam silinməsi.
 *
 * Baza köçürmənin `down()`-u ilə «studiyalı» vəziyyətə qaytarılır, nüsxələr
 * (rol, brif şablonu, avtomatlaşdırma override-ı) qurulur, sonra `up()`.
 */
class RemoveMultiTenancyMigrationTest extends TestCase
{
    use LegacyStudioState;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateFreshInMemoryDatabase();
    }

    public function test_one_studio_keeps_its_data_its_forks_win_and_every_tenant_column_is_dropped(): void
    {
        $world = StudioWorld::make('alfa');
        $studio = $this->restoreStudios();
        $now = now();

        // Rol: studiyanın «designer» nüsxəsi + xüsusi rol; dizayner nüsxəni daşıyır.
        $platformDesigner = DB::table('roles')->whereNull('tenant_id')->where('key', 'designer')->value('id');
        $designerCopy = DB::table('roles')->insertGetId([
            'tenant_id' => $studio, 'key' => 'designer', 'name' => 'Memar',
            'levels' => json_encode([Domain::Payments->value => 1]), 'own_projects_only' => true,
            'is_system' => false, 'active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $custom = DB::table('roles')->insertGetId([
            'tenant_id' => $studio, 'key' => 'smetaci', 'name' => 'Smetaçı',
            'levels' => json_encode([Domain::Budget->value => 3]), 'own_projects_only' => false,
            'is_system' => false, 'active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('users')->where('id', $world->user('designer')->id)->update(['role_id' => $designerCopy]);
        DB::table('users')->where('id', $world->user('visualizer')->id)->update(['role_id' => $custom]);

        // Avtomatlaşdırma: platforma qaydası açıq, studiyanın override-ı söndürür.
        foreach ([[null, true], [$studio, false]] as [$tenantId, $enabled]) {
            DB::table('automation_rules')->insert([
                'tenant_id' => $tenantId, 'code' => 'rule-9', 'name' => 'Gecikmiş tapşırıq',
                'trigger' => 'task.overdue', 'priority' => 'medium', 'enabled' => $enabled,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // Brif: sistem defoltu + studiyanın nüsxəsi; köhnə brif orijinala bağlıdır.
        $system = $this->template(['key' => 'residential', 'is_default' => true]);
        $fork = $this->template(['key' => 'fork-1-abc', 'tenant_id' => $studio, 'forked_from_id' => $system, 'name' => 'Premium brif (şəkilli)']);
        $brief = DB::table('briefs')->insertGetId([
            'tenant_id' => $studio, 'project_id' => $world->project->id, 'brief_template_id' => $system,
            'status' => 'draft', 'created_at' => $now, 'updated_at' => $now,
        ]);

        // Məlumatsız ikinci studiya: yalnız avtomatik yaradılmış nüsxələri var.
        $empty = $this->addStudio('bos');
        $emptyFork = $this->template(['key' => 'fork-2-xyz', 'tenant_id' => $empty, 'forked_from_id' => $system]);
        DB::table('roles')->insert([
            'tenant_id' => $empty, 'key' => 'designer', 'name' => 'Boş studiyanın dizayneri',
            'levels' => json_encode([]), 'own_projects_only' => true, 'is_system' => false, 'active' => true,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        // Platforma admini: studiyasız, rolsuz sahibkar.
        $admin = DB::table('users')->insertGetId([
            'name' => 'Platforma admini', 'email' => 'platform@archi.test', 'password' => bcrypt('secret123'),
            'role' => 'owner', 'is_active' => true, 'is_platform_admin' => true, 'tenant_id' => null,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        $this->removalMigration()->up();

        // Sxem: studiya izi qalmır.
        $this->assertFalse(Schema::hasTable('tenants'));
        foreach ([...LegacyStudios::BUSINESS_TABLES, ...LegacyStudios::CATALOG_TABLES, LegacyStudios::LEDGER_TABLE] as $table) {
            $this->assertFalse(Schema::hasColumn($table, 'tenant_id'), "{$table}.tenant_id qaldı.");
        }
        $this->assertFalse(Schema::hasColumn('brief_templates', 'forked_from_id'));
        $this->assertFalse(Schema::hasColumn('users', 'is_platform_admin'));
        $this->assertTrue(Schema::hasColumn('brief_templates', 'customized_at'));

        // Studiyanın iş məlumatı yerindədir.
        $this->assertDatabaseHas('projects', ['id' => $world->project->id]);
        $this->assertDatabaseHas('clients', ['id' => $world->client->id]);

        // Rollar: bir açar — bir sətir; nüsxənin dəyərləri platforma sətrinə keçib.
        $designer = DB::table('roles')->where('key', 'designer')->sole();
        $this->assertSame($platformDesigner, $designer->id);
        $this->assertSame('Memar', $designer->name);
        $this->assertSame([Domain::Payments->value => 1], json_decode($designer->levels, true));
        $this->assertSame($platformDesigner, DB::table('users')->where('id', $world->user('designer')->id)->value('role_id'));
        $this->assertSame($custom, DB::table('users')->where('id', $world->user('visualizer')->id)->value('role_id'), 'Xüsusi rol qalmalıdır.');

        // Avtomatlaşdırma: studiyanın qərarı qalib gəlib, dublikat yoxdur.
        $this->assertSame(1, DB::table('automation_rules')->where('code', 'rule-9')->count());
        $this->assertFalse((bool) DB::table('automation_rules')->where('code', 'rule-9')->value('enabled'));

        // Brif: nüsxə qalib gəlir və defoltdur; orijinal gizlədilib, köhnə brif ona bağlı qalır.
        $this->assertTrue((bool) DB::table('brief_templates')->where('id', $fork)->value('is_default'));
        $this->assertTrue((bool) DB::table('brief_templates')->where('id', $fork)->value('active'));
        $this->assertFalse((bool) DB::table('brief_templates')->where('id', $system)->value('active'));
        $this->assertFalse((bool) DB::table('brief_templates')->where('id', $system)->value('is_default'));
        $this->assertSame($system, DB::table('briefs')->where('id', $brief)->value('brief_template_id'));
        $this->assertNull(DB::table('brief_templates')->find($emptyFork), 'Məlumatsız studiyanın nüsxəsi silinməlidir.');

        // Keçmiş platforma admini sahibkar kimi qalır.
        $this->assertSame('owner', DB::table('users')->where('id', $admin)->value('role'));
        $this->assertSame(
            DB::table('roles')->where('key', 'owner')->value('id'),
            DB::table('users')->where('id', $admin)->value('role_id'),
        );

        // Unikallıq artıq studiyasızdır.
        $this->expectException(QueryException::class);
        DB::table('roles')->insert(['key' => 'designer', 'name' => 'Dublikat', 'levels' => '[]']);
    }

    public function test_it_aborts_untouched_when_two_studios_hold_business_data(): void
    {
        StudioWorld::make('alfa');
        $first = $this->restoreStudios();

        StudioWorld::make('beta');
        $second = $this->addStudio('beta');
        $this->claimUntaggedRows($second);

        try {
            $this->removalMigration()->up();
            $this->fail('İki məlumatlı studiya ilə köçürmə dayanmalı idi.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('studios:consolidate --keep=<id>', $e->getMessage());
            $this->assertStringContainsString('#'.$first.' ', $e->getMessage());
            $this->assertStringContainsString('#'.$second.' ', $e->getMessage());
            $this->assertStringContainsString('projects: 2', $e->getMessage());
        }

        $this->assertTrue(Schema::hasTable('tenants'), 'Dayanma bazaya toxunmamalıdır.');
        $this->assertTrue(Schema::hasColumn('projects', 'tenant_id'));
        $this->assertSame(2, DB::table('tenants')->count());
        $this->assertSame(4, DB::table('projects')->count());
    }

    public function test_it_aborts_when_dropping_the_studio_would_collide_a_unique_number(): void
    {
        $world = StudioWorld::make('alfa');
        $studio = $this->restoreStudios();

        // Biri studiyanın, biri studiyasız (köhnə) — əvvəl (tenant_id, number) unikal idi.
        foreach ([$studio, null] as $tenantId) {
            DB::table('invoices')->insert([
                'tenant_id' => $tenantId, 'project_id' => $world->project->id, 'client_id' => $world->client->id,
                'number' => 'INV-7', 'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        try {
            $this->removalMigration()->up();
            $this->fail('Toqquşan faktura nömrəsi ilə köçürmə dayanmalı idi.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('invoices.number = «INV-7»', $e->getMessage());
        }

        $this->assertTrue(Schema::hasTable('tenants'));
        $this->assertTrue(Schema::hasColumn('invoices', 'tenant_id'));
    }

    /**
     * QA (2026-10-22): MySQL DDL tranzaksiyasızdır. Əvvəlki cəhd `roles`,
     * `automation_rules` və `brief_templates` cədvəllərinin `tenant_id`-sini
     * silib yarıda dayanıbsa (`tenants` hələ var), təkrar `migrate`
     * birləşdirmə addımlarında «no such column: tenant_id» ilə sınırdı.
     */
    public function test_a_rerun_after_a_partial_failure_completes(): void
    {
        StudioWorld::make('alfa');
        $this->restoreStudios();

        $migration = $this->removalMigration();
        $dropColumn = (new \ReflectionMethod($migration, 'dropColumnCompletely'))->getClosure($migration);
        $dropColumn('roles', 'tenant_id');
        $dropColumn('automation_rules', 'tenant_id');
        $dropColumn('brief_templates', 'forked_from_id');
        $dropColumn('brief_templates', 'tenant_id');

        $this->assertTrue(Schema::hasTable('tenants'));

        $this->removalMigration()->up();

        $this->assertFalse(Schema::hasTable('tenants'));
        $this->assertFalse(Schema::hasColumn('projects', 'tenant_id'));
        $this->assertSame(1, DB::table('roles')->where('key', 'designer')->count());
    }

    /** @param  array<string, mixed>  $attributes */
    private function template(array $attributes): int
    {
        $name = $attributes['name'] ?? 'Yaşayış obyekti';
        unset($attributes['name']);

        return (int) DB::table('brief_templates')->insertGetId($attributes + [
            'name' => json_encode(['az' => $name]),
            'level' => 'premium',
            'is_default' => false,
            'active' => true,
            'position' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
