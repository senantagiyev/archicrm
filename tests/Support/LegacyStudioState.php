<?php

namespace Tests\Support;

use App\Support\Studios\LegacyStudios;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Studiyalar silinməzdən əvvəlki bazanı qurur: `2026_10_22_500000` köçürməsinin
 * `down()`-u `tenants` cədvəlini (bir defolt studiya, id = 1) və bütün
 * `tenant_id` sütunlarını geri qaytarır; mövcud iş sətirləri o studiyaya düşür.
 */
trait LegacyStudioState
{
    /**
     * `RefreshDatabase` YOX: o, testi tranzaksiyaya bükür, SQLite isə
     * tranzaksiya içində `PRAGMA foreign_keys = off`-u nəzərə almır — sxem
     * dəyişikliyindəki cədvəl yenidən qurulması (`drop table`) uşaq sətirləri
     * CASCADE ilə silərdi. `:memory:` bazası hər test üçün təzədir, ona görə
     * sadəcə köçürmələr işlədilir.
     */
    protected function migrateFreshInMemoryDatabase(): void
    {
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
    }

    protected function removalMigration(): Migration
    {
        return require database_path('migrations/2026_10_22_500000_remove_multi_tenancy.php');
    }

    /** @return int defolt studiyanın id-si */
    protected function restoreStudios(): int
    {
        $this->removalMigration()->down();

        return (int) DB::table('tenants')->min('id');
    }

    protected function addStudio(string $slug): int
    {
        return (int) DB::table('tenants')->insertGetId([
            'name' => ucfirst($slug).' Studio', 'slug' => $slug, 'active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** `tenant_id`-si boş olan bütün iş sətirlərini studiyaya yazır. */
    protected function claimUntaggedRows(int $tenantId): void
    {
        foreach (LegacyStudios::businessTables() as $table) {
            DB::table($table)->whereNull('tenant_id')->update(['tenant_id' => $tenantId]);
        }
    }
}
