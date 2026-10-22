<?php

use App\Support\AccessMatrix;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rollar vahid modelə keçir (sahibkar, 2026-10-22): Komanda formasında TƏK
 * «Rol» seçimi var və o, `users.role_id`-yə yazılır. «Baza rolu» (`users.role`
 * enum-u) yalnız kodun bildiriş/sahibkar yoxlamaları üçün qalır.
 *
 * 1) Altı əsas rolun platforma sətri (tenant_id = NULL) yoxdursa yaradılır —
 *    əks halda seçimdə heç nə olmaz. `RoleSeeder` ilə eyni məlumat, mövcud
 *    sətrə (admin redaktəsinə) TOXUNULMUR.
 * 2) `role_id`-si boş işçiyə HAZIRDA həll olunduğu sətir yazılır: studiyanın
 *    öz nüsxəsi, yoxdursa platforma sətri (`Role::forTenant` qaydası). Giriş
 *    hüququ dəyişmir — `AccessMatrix` eyni sətri əvvəl açar üzrə tapırdı.
 *
 * İdempotentdir: yalnız çatışmayan sətirlər və boş `role_id`-lər doldurulur.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        // Studiyalar 2026_10_22_500000 ilə silinib — köçürmə ondan sonra da
        // (məs. testdə) işlədilə bilsin deyə `tenant_id` yalnız varsa nəzərə alınır.
        $tenanted = Schema::hasColumn('roles', 'tenant_id') && Schema::hasColumn('users', 'tenant_id');

        foreach (AccessMatrix::systemRoles() as $key => $role) {
            $exists = DB::table('roles')
                ->when($tenanted, fn ($query) => $query->whereNull('tenant_id'))
                ->where('key', $key)
                ->exists();

            if (! $exists) {
                DB::table('roles')->insert([
                    'key' => $key,
                    'name' => $role['name'],
                    'levels' => json_encode($role['levels']),
                    'own_projects_only' => $role['own'],
                    'is_system' => true,
                    'active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        DB::table('users')
            ->whereNull('role_id')
            ->whereNotNull('role')
            ->select($tenanted ? ['id', 'tenant_id', 'role'] : ['id', 'role'])
            ->chunkById(200, function ($users) use ($tenanted): void {
                foreach ($users as $user) {
                    $roleId = DB::table('roles')
                        ->where('key', $user->role)
                        ->when($tenanted, fn ($query) => $query
                            ->where(fn ($inner) => $inner->whereNull('tenant_id')->orWhere('tenant_id', $user->tenant_id))
                            // Studiyanın nüsxəsi platforma sətrindən öndədir.
                            ->orderByRaw('tenant_id is null'))
                        ->value('id');

                    if ($roleId !== null) {
                        DB::table('users')->where('id', $user->id)->update(['role_id' => $roleId]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Geri qaytarılmır: `role_id` əvvəl də həmin sətirə həll olunurdu.
    }
};
