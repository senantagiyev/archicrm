<?php

namespace App\Support\Studios;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Köhnə çox-studiyalı (multi-tenant) məlumatın oxunması və təmizlənməsi.
 *
 * Studiyalar 2026-10-22-də tam silindi (sistem tək studiyalıdır). Bu sinfi
 * yalnız iki yer işlədir və hər ikisi `tenants` cədvəli / `tenant_id`
 * sütunları hələ MÖVCUD olduğu anda işləyir:
 *  - `2026_10_22_500000_remove_multi_tenancy` köçürməsi (yoxlama + birləşdirmə);
 *  - `studios:consolidate` əmri (köçürmədən ƏVVƏL artıq studiyaları silmək).
 *
 * Hər şey sorğu qurucusu ilədir (model hook-ları, activity log, soft delete
 * scope-ları iştirak etmir). Köçürmələr birləşdirilənə (squash) qədər silmə.
 */
final class LegacyStudios
{
    /**
     * İş məlumatı olan (əvvəl `BelongsToTenant` işlədən) cədvəllər — SİLMƏ
     * SIRASI ilə: əvvəl uşaqlar, sonra valideynlər. Bütün xarici açarlar
     * `cascade` / `set null`-dur, sıra yalnız aydınlıq və hesabat üçündür.
     *
     * @var list<string>
     */
    public const BUSINESS_TABLES = [
        'approvals',
        'change_requests',
        'project_decisions',
        'punch_list_issues',
        'diary_entries',
        'deliverable_versions',
        'deliverables',
        'procurement_file_versions',
        'procurement_files',
        'specification_items',
        'payments',
        'invoices',
        'procurement_items',
        'budget_lines',
        'documents',
        'project_files',
        'time_entries',
        'tasks',
        'meetings',
        'stages',
        'briefs',
        'expenses',
        'purchase_orders',
        'suppliers',
        'projects',
        'leads',
        'client_users',
        'clients',
        'users',
    ];

    /**
     * Ortaq kataloqlar: `tenant_id = NULL` platforma sətri, dolu — studiyanın
     * öz nüsxəsi / öz sətri (copy-on-write).
     *
     * @var list<string>
     */
    public const CATALOG_TABLES = ['roles', 'automation_rules', 'brief_templates'];

    /** Dedup jurnalı — `tenant_id = 0` «studiyasız» deməkdir. */
    public const LEDGER_TABLE = 'automation_runs';

    public static function present(): bool
    {
        return Schema::hasTable('tenants');
    }

    /** @return list<string> mövcud və `tenant_id` sütunu olan iş cədvəlləri */
    public static function businessTables(): array
    {
        return array_values(array_filter(
            self::BUSINESS_TABLES,
            fn (string $table): bool => Schema::hasTable($table) && Schema::hasColumn($table, 'tenant_id'),
        ));
    }

    /** @return list<string> */
    public static function catalogTables(): array
    {
        return array_values(array_filter(
            self::CATALOG_TABLES,
            fn (string $table): bool => Schema::hasTable($table) && Schema::hasColumn($table, 'tenant_id'),
        ));
    }

    /** @return array<int, array{name: string, slug: string}> */
    public static function tenants(): array
    {
        if (! self::present()) {
            return [];
        }

        return DB::table('tenants')->orderBy('id')->get(['id', 'name', 'slug'])
            ->mapWithKeys(fn ($tenant) => [(int) $tenant->id => ['name' => (string) $tenant->name, 'slug' => (string) $tenant->slug]])
            ->all();
    }

    /**
     * Studiya üzrə iş məlumatının sayı (yalnız sətri olan studiyalar və
     * cədvəllər). Soft-delete edilmiş sətirlər də sayılır — onlar da həmin
     * studiyanın məlumatıdır.
     *
     * @return array<int, array<string, int>> tenant id => [cədvəl => say]
     */
    public static function businessCountsByTenant(): array
    {
        $counts = [];

        foreach (self::businessTables() as $table) {
            $rows = DB::table($table)
                ->whereNotNull('tenant_id')
                ->selectRaw('tenant_id, count(*) as aggregate')
                ->groupBy('tenant_id')
                ->get();

            foreach ($rows as $row) {
                $counts[(int) $row->tenant_id][$table] = (int) $row->aggregate;
            }
        }

        ksort($counts);

        return $counts;
    }

    /**
     * Studiyaların silinəcək sətirləri (iş + kataloq + jurnal), cədvəl üzrə.
     *
     * @param  list<int>  $tenantIds
     * @return array<string, int>
     */
    public static function rowCounts(array $tenantIds): array
    {
        if ($tenantIds === []) {
            return [];
        }

        $counts = [];

        foreach ([...self::businessTables(), ...self::catalogTables()] as $table) {
            $count = DB::table($table)->whereIn('tenant_id', $tenantIds)->count();

            if ($count > 0) {
                $counts[$table] = $count;
            }
        }

        if (Schema::hasTable(self::LEDGER_TABLE) && Schema::hasColumn(self::LEDGER_TABLE, 'tenant_id')) {
            $count = DB::table(self::LEDGER_TABLE)->whereIn('tenant_id', $tenantIds)->count();

            if ($count > 0) {
                $counts[self::LEDGER_TABLE] = $count;
            }
        }

        return $counts;
    }

    /**
     * Silinən sətirlərin istinad etdiyi fayllar (disk üzərində QALIR — əmr
     * onları yalnız siyahıya alır ki, operator istəsə əl ilə silsin).
     *
     * @param  list<int>  $tenantIds
     * @return list<string> «cədvəl.sütun: yol»
     */
    public static function files(array $tenantIds): array
    {
        if ($tenantIds === []) {
            return [];
        }

        $files = [];

        foreach (self::businessTables() as $table) {
            foreach (Schema::getColumnListing($table) as $column) {
                if (! preg_match('/(^path$|_path$|^attachment$)/', $column)) {
                    continue;
                }

                $paths = DB::table($table)->whereIn('tenant_id', $tenantIds)->whereNotNull($column)->pluck($column);

                foreach ($paths as $path) {
                    if (is_string($path) && $path !== '') {
                        $files[] = $table.'.'.$column.': '.$path;
                    }
                }
            }
        }

        return $files;
    }

    /**
     * Verilmiş studiyaların BÜTÜN sətirlərini silir, `$keep` studiyasını saxlayır.
     *
     * Qorunanlar (silinmir, `$keep`-ə köçürülür): saxlanılan briflərin istifadə
     * etdiyi yad brif şablonu (və ya cavabları olan sualları). Saxlanılan
     * işçilərin baxdığı yad rol sətri platformanın eyni açarlı sətrinə, o da
     * yoxdursa boşa (`users.role` açarı ilə həll olunur) yönəldilir.
     *
     * @param  list<int>  $tenantIds
     * @return array<string, int> cədvəl => silinən sətir sayı
     */
    public static function purge(array $tenantIds, ?int $keep): array
    {
        $tenantIds = array_values(array_diff($tenantIds, [$keep]));

        if ($tenantIds === []) {
            return [];
        }

        $deleted = [];

        $userIds = Schema::hasColumn('users', 'tenant_id')
            ? DB::table('users')->whereIn('tenant_id', $tenantIds)->pluck('id')->all()
            : [];
        $clientUserIds = Schema::hasColumn('client_users', 'tenant_id')
            ? DB::table('client_users')->whereIn('tenant_id', $tenantIds)->pluck('id')->all()
            : [];

        foreach (self::businessTables() as $table) {
            $count = DB::table($table)->whereIn('tenant_id', $tenantIds)->delete();

            if ($count > 0) {
                $deleted[$table] = $count;
            }
        }

        // Polimorf sətirlərin xarici açarı yoxdur — silinən hesabların bildirişləri.
        if (Schema::hasTable('notifications')) {
            $count = DB::table('notifications')
                ->where(fn ($query) => $query
                    ->where(fn ($q) => $q->where('notifiable_type', 'user')->whereIn('notifiable_id', $userIds ?: [0]))
                    ->orWhere(fn ($q) => $q->where('notifiable_type', 'client_user')->whereIn('notifiable_id', $clientUserIds ?: [0])))
                ->delete();

            if ($count > 0) {
                $deleted['notifications'] = $count;
            }
        }

        $deleted += self::purgeRoles($tenantIds);
        $deleted += self::purgeBriefTemplates($tenantIds, $keep);

        if (Schema::hasColumn('automation_rules', 'tenant_id')) {
            $count = DB::table('automation_rules')->whereIn('tenant_id', $tenantIds)->delete();

            if ($count > 0) {
                $deleted['automation_rules'] = $count;
            }
        }

        if (Schema::hasTable(self::LEDGER_TABLE) && Schema::hasColumn(self::LEDGER_TABLE, 'tenant_id')) {
            $count = DB::table(self::LEDGER_TABLE)->whereIn('tenant_id', $tenantIds)->delete();

            if ($count > 0) {
                $deleted[self::LEDGER_TABLE] = $count;
            }
        }

        if (self::present()) {
            $deleted['tenants'] = DB::table('tenants')->whereIn('id', $tenantIds)->delete();
        }

        return $deleted;
    }

    /**
     * @param  list<int>  $tenantIds
     * @return array<string, int>
     */
    private static function purgeRoles(array $tenantIds): array
    {
        if (! Schema::hasColumn('roles', 'tenant_id')) {
            return [];
        }

        $roles = DB::table('roles')->whereIn('tenant_id', $tenantIds)->get(['id', 'key']);

        foreach ($roles as $role) {
            $platformId = DB::table('roles')->whereNull('tenant_id')->where('key', $role->key)->value('id');

            DB::table('users')->where('role_id', $role->id)->update(['role_id' => $platformId]);
        }

        $count = DB::table('roles')->whereIn('id', $roles->pluck('id'))->delete();

        return $count > 0 ? ['roles' => $count] : [];
    }

    /**
     * @param  list<int>  $tenantIds
     * @return array<string, int>
     */
    private static function purgeBriefTemplates(array $tenantIds, ?int $keep): array
    {
        if (! Schema::hasColumn('brief_templates', 'tenant_id')) {
            return [];
        }

        $deletable = [];

        foreach (DB::table('brief_templates')->whereIn('tenant_id', $tenantIds)->pluck('id') as $templateId) {
            $sectionIds = DB::table('brief_sections')->where('brief_template_id', $templateId)->pluck('id');
            $questionIds = DB::table('brief_questions')->whereIn('brief_section_id', $sectionIds)->pluck('id');

            $inUse = DB::table('briefs')->where('brief_template_id', $templateId)->exists()
                || ($questionIds->isNotEmpty() && DB::table('brief_answers')->whereIn('brief_question_id', $questionIds)->exists());

            if ($inUse) {
                // Saxlanılan layihənin brifi ona baxır — silmək cavabları/sualları
                // itirərdi. Şablon qalır və saxlanılan studiyaya keçir.
                DB::table('brief_templates')->where('id', $templateId)->update(['tenant_id' => $keep]);

                continue;
            }

            $deletable[] = $templateId;
        }

        if ($deletable === []) {
            return [];
        }

        $sectionIds = DB::table('brief_sections')->whereIn('brief_template_id', $deletable)->pluck('id');
        DB::table('brief_questions')->whereIn('brief_section_id', $sectionIds)->delete();
        DB::table('brief_sections')->whereIn('id', $sectionIds)->delete();

        // Başqa studiyanın nüsxəsi bu şablondan törəyibsə — əlaqə qırılır.
        if (Schema::hasColumn('brief_templates', 'forked_from_id')) {
            DB::table('brief_templates')->whereIn('forked_from_id', $deletable)->update(['forked_from_id' => null]);
        }

        return ['brief_templates' => DB::table('brief_templates')->whereIn('id', $deletable)->delete()];
    }
}
