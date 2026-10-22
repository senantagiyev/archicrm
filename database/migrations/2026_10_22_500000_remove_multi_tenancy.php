<?php

use App\Support\Studios\LegacyStudios;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Studiyalar (multi-tenancy) TAM silinir — sistem tək studiyalıdır (sahibkar,
 * 2026-10-22, bənd 11 «Tam silinsin»).
 *
 * QƏRARLAR (hamısı sorğu qurucusu ilə, MySQL + SQLite):
 *
 * 1. ƏSAS STUDİYA = iş məlumatı (layihə, müştəri, işçi, ödəniş… —
 *    `LegacyStudios::BUSINESS_TABLES`, soft-delete edilmişlər də) olan YEGANƏ
 *    studiya. Belə studiya İKİ və daha çoxdursa köçürmə HEÇ NƏYƏ TOXUNMADAN
 *    dayanır və studiyaları saylarla sadalayır: operator əvvəlcə
 *    `php artisan studios:consolidate --keep=<id>` işlətməlidir. Səssiz
 *    birləşdirmə YOXDUR. Heç bir studiyada məlumat yoxdursa, ən kiçik id əsasdır.
 *
 * 2. Qalan (məlumatsız) studiyaların kataloq sətirləri — rol nüsxələri, brif
 *    şablonu nüsxələri (məs. avtomatik yaradılmış «Premium brif (şəkilli)»),
 *    avtomatlaşdırma override-ları, dedup jurnalı — silinir
 *    (`LegacyStudios::purge`). İstifadədə olan şablon silinmir.
 *
 * 3. ROLLAR — bir rol, bir sətir: əsas studiyanın platforma rolunun nüsxəsi
 *    varsa, nüsxənin adı / səviyyələri / «öz layihələri» / aktivliyi
 *    PLATFORMA sətrinə köçürülür (platforma sətrinin id-si və `is_system`
 *    qalır — `users.role_id` FK-ları və seeder ona bağlıdır), nüsxəni daşıyan
 *    işçilər platforma sətrinə yönəldilir, nüsxə silinir. Studiyanın xüsusi
 *    rolları (platformada olmayan açar) olduğu kimi qalır.
 *
 * 4. BRİF ŞABLONLARI — nüsxə qalib gəlir: nüsxə adi şablon kimi qalır (id
 *    dəyişmir), orijinal sistem şablonu DEAKTİV edilir (silinmir — ona bağlı
 *    briflər və cavablar öz şablon id-lərini saxlayır). Orijinal defolt idisə,
 *    defolt nüsxəyə keçir. Seeder deaktiv/defolt bayraqlarını artıq yalnız
 *    yaradılışda yazır, yəni orijinal yenidən «oyanmır».
 *    Yeni sütun `customized_at`: sistem şablonu indi birbaşa redaktə olunur;
 *    redaktə edilmiş şablona seeder toxunmur.
 *
 * 5. AVTOMATLAŞDIRMA — studiyanın override-ı qalib gəlir: onun `enabled`
 *    dəyəri platforma sətrinə yazılır, override silinir. Platformada olmayan
 *    kodlu sətir qalır.
 *
 * 6. Platforma admini (`tenant_id = NULL` işçi) giriş hüququnu saxlayır:
 *    `role` boşdursa sahibkar olur; `role_id` boş olan hər işçiyə açar üzrə rol
 *    sətri yazılır. `users.is_platform_admin` silinir.
 *
 * 7. UNİKALLIQ: `roles (tenant_id,key)` → `key`, `automation_rules
 *    (tenant_id,code)` → `code`, `invoices (tenant_id,number)` → `number`,
 *    `automation_runs (tenant_id,rule_code,dedup_key)` → `(rule_code,dedup_key)`,
 *    `brief_templates (tenant_id,forked_from_id)` → silinir. Toqquşma
 *    (eyni açar/kod/nömrə iki sətirdə) varsa köçürmə AYDIN mesajla dayanır —
 *    istisna: dedup jurnalı (`automation_runs`), orada təkrar yalnız «artıq
 *    göndərilib» deməkdir və ən kiçik id saxlanılır.
 *
 * 8. Bütün `tenant_id` sütunları (FK + indekslər), `brief_templates
 *    .forked_from_id` və SONDA `tenants` cədvəli silinir.
 *
 * Məlumat dəyişiklikləri tranzaksiyadadır və BÜTÜN yoxlamalar sxem
 * dəyişikliyindən ƏVVƏL gedir — dayanma halında baza toxunulmamış qalır.
 *
 * down(): yalnız SXEMİ bərpa edir (best-effort): `tenants` + bir defolt studiya,
 * nullable `tenant_id` sütunları (iş sətirləri defolt studiyaya yazılır,
 * kataloq sətirləri platforma səviyyəli qalır), köhnə unikal indekslər,
 * `forked_from_id`, `is_platform_admin`. Silinmiş studiyalar, nüsxə əlaqələri
 * və birləşdirilmiş rol/qayda nüsxələri GERİ GƏLMİR.
 */
return new class extends Migration
{
    /**
     * Köçürmə xarici tranzaksiyaya BÜKÜLMÜR: SQLite-da FK sütununu silmək cədvəli
     * yenidən qurur (`drop table`), Laravel bunun üçün `PRAGMA foreign_keys = off`
     * edir — tranzaksiya içində isə bu pragma heç nə etmir və `drop table`
     * uşaq sətirləri CASCADE ilə silərdi. MySQL-də DDL onsuz da avtomatik
     * commit olunur. Məlumat dəyişiklikləri `up()` içində öz tranzaksiyasındadır.
     */
    public $withinTransaction = false;

    /** Kataloqlar: tenant sütunu ilə yanaşı birləşmiş unikal indekslər. */
    private const UNIQUES = [
        'roles' => [['key'], 'roles_key_unique'],
        'automation_rules' => [['code'], 'automation_rules_code_unique'],
        'invoices' => [['number'], 'invoices_number_unique'],
        'automation_runs' => [['rule_code', 'dedup_key'], 'automation_runs_rule_code_dedup_key_unique'],
    ];

    public function up(): void
    {
        if (LegacyStudios::present()) {
            $primary = $this->primaryTenant();

            DB::transaction(function () use ($primary): void {
                LegacyStudios::purge(array_keys(LegacyStudios::tenants()), $primary);

                if ($primary !== null) {
                    $this->mergeRoleCopies($primary);
                    $this->mergeAutomationOverrides($primary);
                    $this->mergeBriefTemplateForks($primary);
                }

                $this->dedupeAutomationRuns();
                $this->assertNoCollisions();
                $this->keepPlatformAdminsWorking();
            });
        }

        foreach ($this->tablesWithColumn('tenant_id') as $table) {
            $this->dropColumnCompletely($table, 'tenant_id');
        }

        if (Schema::hasColumn('brief_templates', 'forked_from_id')) {
            $this->dropColumnCompletely('brief_templates', 'forked_from_id');
        }

        foreach (self::UNIQUES as $table => [$columns, $name]) {
            if (Schema::hasTable($table) && ! $this->hasIndex($table, $name)) {
                Schema::table($table, fn (Blueprint $t) => $t->unique($columns, $name));
            }
        }

        if (! Schema::hasColumn('brief_templates', 'customized_at')) {
            Schema::table('brief_templates', function (Blueprint $table): void {
                $table->timestamp('customized_at')->nullable()->after('position');
            });
        }

        if (Schema::hasColumn('users', 'is_platform_admin')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('is_platform_admin'));
        }

        Schema::dropIfExists('tenants');
    }

    public function down(): void
    {
        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->boolean('active')->default(true);
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        $defaultId = DB::table('tenants')->insertGetId([
            'name' => (string) config('app.name', 'ARCHI Studio'),
            'slug' => 'archi',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (LegacyStudios::BUSINESS_TABLES as $table) {
            if (! Schema::hasTable($table) || Schema::hasColumn($table, 'tenant_id')) {
                continue;
            }

            Schema::table($table, function (Blueprint $t): void {
                $t->foreignId('tenant_id')->nullable()->after('id')->constrained()->nullOnDelete();
                $t->index('tenant_id');
            });

            DB::table($table)->update(['tenant_id' => $defaultId]);
        }

        foreach (['projects', 'tasks', 'payments', 'clients'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->index(['tenant_id', 'status'], $table.'_tenant_status_index'));
        }

        foreach (self::UNIQUES as $table => [, $name]) {
            if ($this->hasIndex($table, $name)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropUnique($name));
            }
        }

        Schema::table('invoices', fn (Blueprint $t) => $t->unique(['tenant_id', 'number'], 'invoices_tenant_number_unique'));

        Schema::table('roles', function (Blueprint $t): void {
            $t->foreignId('tenant_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $t->unique(['tenant_id', 'key'], 'roles_tenant_key_unique');
        });

        Schema::table('automation_rules', function (Blueprint $t): void {
            $t->foreignId('tenant_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $t->unique(['tenant_id', 'code'], 'automation_rules_tenant_code_unique');
        });

        Schema::table('automation_runs', function (Blueprint $t): void {
            $t->unsignedBigInteger('tenant_id')->default(0)->after('id');
            $t->unique(['tenant_id', 'rule_code', 'dedup_key'], 'automation_runs_tenant_rule_dedup_unique');
        });

        Schema::table('brief_templates', function (Blueprint $t): void {
            $t->dropColumn('customized_at');
        });

        Schema::table('brief_templates', function (Blueprint $t): void {
            $t->foreignId('tenant_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $t->foreignId('forked_from_id')->nullable()->after('created_by_user_id')
                ->constrained('brief_templates')->nullOnDelete();
            $t->unique(['tenant_id', 'forked_from_id'], 'brief_templates_tenant_fork_unique');
        });

        // Fərdi brif şablonları əvvəl studiyaya məxsus idi.
        DB::table('brief_templates')
            ->whereNotIn('key', ['quick', 'residential', 'commercial'])
            ->update(['tenant_id' => $defaultId]);

        Schema::table('users', function (Blueprint $t): void {
            $t->boolean('is_platform_admin')->default(false)->after('is_active');
        });
    }

    /** İş məlumatı olan yeganə studiya; ikisi varsa — dayan. */
    private function primaryTenant(): ?int
    {
        $tenants = LegacyStudios::tenants();
        $withData = LegacyStudios::businessCountsByTenant();

        if (count($withData) > 1) {
            $lines = [];

            foreach ($withData as $tenantId => $counts) {
                arsort($counts);
                $summary = collect($counts)->map(fn (int $count, string $table) => "{$table}: {$count}")->implode(', ');
                $name = $tenants[$tenantId]['name'] ?? '(silinmiş studiya)';
                $lines[] = "  #{$tenantId} «{$name}» — ".array_sum($counts)." sətir ({$summary})";
            }

            throw new RuntimeException(
                'Studiyaları silmək olmur: iş məlumatı olan '.count($withData)." studiya var.\n"
                .implode("\n", $lines)."\n"
                .'Sistem tək studiyalı olur və məlumatı səssizcə birləşdirmək olmaz. Saxlanılacaq studiyanı seçin, '
                .'əvvəlcə `php artisan studios:consolidate --keep=<id> --dry-run` ilə nəyin silinəcəyinə baxın, '
                .'sonra `php artisan studios:consolidate --keep=<id>` işlədin və köçürməni təkrarlayın. Bazaya heç nə yazılmayıb.'
            );
        }

        if ($withData !== []) {
            return (int) array_key_first($withData);
        }

        return $tenants === [] ? null : (int) array_key_first($tenants);
    }

    /** Studiyanın platforma rolu nüsxəsi platforma sətrinə yazılır, nüsxə silinir. */
    private function mergeRoleCopies(int $tenantId): void
    {
        // MySQL DDL tranzaksiyasızdır: əvvəlki cəhd sütunu silib yarıda
        // dayanıbsa, təkrar işlətmədə bu addım keçilir (artıq birləşdirilib).
        if (! Schema::hasColumn('roles', 'tenant_id')) {
            return;
        }

        $copies = DB::table('roles')->where('tenant_id', $tenantId)->get();

        foreach ($copies as $copy) {
            $platform = DB::table('roles')->whereNull('tenant_id')->where('key', $copy->key)->orderBy('id')->first();

            if ($platform === null) {
                continue; // Studiyanın xüsusi rolu — olduğu kimi qalır.
            }

            DB::table('roles')->where('id', $platform->id)->update([
                'name' => $copy->name,
                'levels' => $copy->levels,
                'own_projects_only' => $copy->own_projects_only,
                'active' => $copy->active,
                'updated_at' => now(),
            ]);

            DB::table('users')->where('role_id', $copy->id)->update(['role_id' => $platform->id]);
            DB::table('roles')->where('id', $copy->id)->delete();
        }
    }

    /** Studiyanın override-ı platforma sətrinə yazılır, override silinir. */
    private function mergeAutomationOverrides(int $tenantId): void
    {
        if (! Schema::hasColumn('automation_rules', 'tenant_id')) {
            return;
        }

        foreach (DB::table('automation_rules')->where('tenant_id', $tenantId)->get() as $override) {
            $platform = DB::table('automation_rules')->whereNull('tenant_id')->where('code', $override->code)->orderBy('id')->first();

            if ($platform === null) {
                continue;
            }

            DB::table('automation_rules')->where('id', $platform->id)->update([
                'enabled' => $override->enabled,
                'updated_at' => now(),
            ]);
            DB::table('automation_rules')->where('id', $override->id)->delete();
        }
    }

    /** Nüsxə qalib gəlir: orijinal deaktiv olur, defolt nüsxəyə keçir. */
    private function mergeBriefTemplateForks(int $tenantId): void
    {
        if (! Schema::hasColumn('brief_templates', 'tenant_id') || ! Schema::hasColumn('brief_templates', 'forked_from_id')) {
            return;
        }

        $forks = DB::table('brief_templates')
            ->where('tenant_id', $tenantId)
            ->whereNotNull('forked_from_id')
            ->get(['id', 'forked_from_id']);

        foreach ($forks as $fork) {
            $original = DB::table('brief_templates')->where('id', $fork->forked_from_id)->first(['id', 'is_default']);

            if ($original === null) {
                continue;
            }

            if ($original->is_default) {
                DB::table('brief_templates')->where('id', $fork->id)->update(['is_default' => true, 'updated_at' => now()]);
            }

            DB::table('brief_templates')->where('id', $original->id)->update([
                'active' => false,
                'is_default' => false,
                'updated_at' => now(),
            ]);
        }
    }

    /** Jurnalda təkrar yalnız «artıq göndərilib» deməkdir — ən kiçik id qalır. */
    private function dedupeAutomationRuns(): void
    {
        if (! Schema::hasTable('automation_runs')) {
            return;
        }

        $duplicates = DB::table('automation_runs')
            ->select('rule_code', 'dedup_key')
            ->groupBy('rule_code', 'dedup_key')
            ->havingRaw('count(*) > 1')
            ->get();

        foreach ($duplicates as $duplicate) {
            $ids = DB::table('automation_runs')
                ->where('rule_code', $duplicate->rule_code)
                ->where('dedup_key', $duplicate->dedup_key)
                ->orderBy('id')
                ->pluck('id');

            DB::table('automation_runs')->whereIn('id', $ids->slice(1)->values())->delete();
        }
    }

    /** `tenant_id` unikal indeksdən çıxanda toqquşacaq sətirlər varsa — dayan. */
    private function assertNoCollisions(): void
    {
        $problems = [];

        foreach (['roles' => 'key', 'automation_rules' => 'code', 'invoices' => 'number'] as $table => $column) {
            $duplicates = DB::table($table)
                ->select($column)
                ->selectRaw('count(*) as aggregate')
                ->groupBy($column)
                ->havingRaw('count(*) > 1')
                ->pluck('aggregate', $column);

            foreach ($duplicates as $value => $count) {
                $problems[] = "  {$table}.{$column} = «{$value}» — {$count} sətir";
            }
        }

        if ($problems !== []) {
            throw new RuntimeException(
                "Studiyaları silmək olmur: `tenant_id` unikal indeksdən çıxanda bu dəyərlər toqquşur:\n"
                .implode("\n", $problems)."\n"
                .'Təkrarları əl ilə həll edin (birini silin və ya nömrəsini/açarını dəyişin) və köçürməni təkrarlayın. Bazaya heç nə yazılmayıb.'
            );
        }
    }

    private function keepPlatformAdminsWorking(): void
    {
        if (Schema::hasColumn('users', 'tenant_id')) {
            DB::table('users')->whereNull('tenant_id')->whereNull('role')->update(['role' => 'owner']);
        }

        DB::table('users')
            ->whereNull('role_id')
            ->whereNotNull('role')
            ->select(['id', 'role'])
            ->orderBy('id')
            ->chunk(200, function ($users): void {
                foreach ($users as $user) {
                    $roleId = DB::table('roles')->where('key', $user->role)->orderBy('id')->value('id');

                    if ($roleId !== null) {
                        DB::table('users')->where('id', $user->id)->update(['role_id' => $roleId]);
                    }
                }
            });
    }

    /** @return list<string> */
    private function tablesWithColumn(string $column): array
    {
        $tables = [...LegacyStudios::BUSINESS_TABLES, ...LegacyStudios::CATALOG_TABLES, LegacyStudios::LEDGER_TABLE];

        return array_values(array_filter($tables, fn (string $table): bool => Schema::hasTable($table) && Schema::hasColumn($table, $column)));
    }

    /**
     * Sütun FK + indekslərlə birlikdə silinir. Sıra MySQL üçün vacibdir: əvvəl
     * FK (onun daşıyıcı indeksi başqa cür silinmir), sonra sütunu ehtiva edən
     * bütün indekslər, sonda sütun. SQLite-da FK sütun üzrə silinir (cədvəl
     * yenidən qurulur), indekslər `alter table drop column`-dan əvvəl getməlidir.
     */
    private function dropColumnCompletely(string $table, string $column): void
    {
        $foreignKeys = array_filter(Schema::getForeignKeys($table), fn (array $fk): bool => $fk['columns'] === [$column]);

        if ($foreignKeys !== []) {
            Schema::table($table, function (Blueprint $t) use ($foreignKeys, $column): void {
                foreach ($foreignKeys as $fk) {
                    DB::getDriverName() === 'sqlite' || empty($fk['name'])
                        ? $t->dropForeign([$column])
                        : $t->dropForeign($fk['name']);
                }
            });
        }

        $indexes = array_filter(
            Schema::getIndexes($table),
            fn (array $index): bool => ! $index['primary'] && in_array($column, $index['columns'], true),
        );

        if ($indexes !== []) {
            Schema::table($table, function (Blueprint $t) use ($indexes): void {
                foreach ($indexes as $index) {
                    $index['unique'] ? $t->dropUnique($index['name']) : $t->dropIndex($index['name']);
                }
            });
        }

        Schema::table($table, fn (Blueprint $t) => $t->dropColumn($column));
    }

    private function hasIndex(string $table, string $name): bool
    {
        return collect(Schema::getIndexes($table))->contains(fn (array $index): bool => $index['name'] === $name);
    }
};
