<?php

namespace App\Models;

use App\Enums\AccessLevel;
use App\Enums\Domain;
use App\Enums\StaffRole;
use App\Support\AccessMatrix;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A DB-backed access role (TZ V1.2). System roles mirror the StaffRole enum and
 * are seeded from AccessMatrix; custom roles are created by owners. The `levels`
 * map is {domain value => AccessLevel int}.
 */
class Role extends Model
{
    protected $fillable = ['key', 'name', 'levels', 'own_projects_only', 'is_system', 'active'];

    protected function casts(): array
    {
        return [
            'levels' => 'array',
            'own_projects_only' => 'boolean',
            'is_system' => 'boolean',
            'active' => 'boolean',
        ];
    }

    /** One row per role (`key` is unique); every role is edited in place. */
    protected static function booted(): void
    {
        // İdarəetmə (Rəhbər paneli = Tam) Komanda və Rollara girişin yeganə
        // açarıdır. Bu hüququ verən rolu deaktiv etmək və ya səviyyəsini
        // endirmək, onu başqa heç bir aktiv işçi daşımırsa, sistemi bağlayır —
        // hüququ geri qaytaracaq adam qalmır (yalnız baza ilə). `User`-in son
        // sahibkar qapısı bunu tutmur: daşıyıcıların `users.role`-u dəyişmir
        // (əsas rol) və ya sorğu ilə yenilənir (`syncHolderBaseRoles`).
        static::updating(function (self $role): void {
            if (! $role->isDirty(['active', 'levels']) || $role->grantsGovernance() || ! $role->grantedGovernanceBefore()) {
                return;
            }

            if (! static::someoneElseGoverns($role)) {
                throw new \RuntimeException(
                    'Bu rol Komanda və Rollar bölməsinə girişi olan yeganə roldur. Onu deaktiv etsəniz və ya «Rəhbər paneli» səviyyəsini endirsəniz, heç kim rolları idarə edə bilməyəcək. Əvvəlcə başqa işçiyə bu hüququ olan rol verin.'
                );
            }
        });

        static::deleting(function (self $role): void {
            // `users.role_id` FK `nullOnDelete`-dir, yəni rolu silmək onu daşıyan
            // işçiləri SƏSSİZCƏ baza roluna qaytarır — məhdudlaşdırıcı xüsusi
            // rolu silmək məhdudiyyəti silir, işçi isə birdən-birə daha çox
            // görməyə başlayır. Modeldə saxlanılır ki, konsol və idxal yolu da
            // eyni qaydadan keçsin.
            $holders = User::where('role_id', $role->getKey())->count();

            if ($holders > 0) {
                throw new \RuntimeException(
                    'Bu rol '.$holders.' işçiyə təyin olunub. Əvvəlcə onlara başqa rol verin, sonra silin.'
                );
            }
        });
    }

    /** Rol hazırda idarəetmə hüququ (Rəhbər paneli = Tam) verirmi. */
    public function grantsGovernance(): bool
    {
        return (bool) $this->active && $this->level(Domain::OwnerDashboard)->atLeast(AccessLevel::Full);
    }

    /** Bazadakı (dəyişiklikdən əvvəlki) vəziyyətdə idarəetmə hüququ verirdimi. */
    private function grantedGovernanceBefore(): bool
    {
        $levels = (array) ($this->getOriginal('levels') ?? []);
        $level = AccessLevel::tryFrom((int) ($levels[Domain::OwnerDashboard->value] ?? 0)) ?? AccessLevel::None;

        return (bool) $this->getRawOriginal('active') && $level->atLeast(AccessLevel::Full);
    }

    /**
     * Bu rolu DAŞIMAYAN aktiv işçilərdən biri idarəetmə hüququna malikdirmi
     * (onların hüququ bu rolun dəyişməsindən asılı deyil).
     */
    private static function someoneElseGoverns(self $role): bool
    {
        AccessMatrix::flushCache();

        return User::query()
            ->where('is_active', true)
            ->get()
            ->reject(fn (User $user): bool => (int) Role::effectiveFor($user)?->getKey() === (int) $role->getKey())
            ->contains(fn (User $user): bool => AccessMatrix::allows($user, Domain::OwnerDashboard, AccessLevel::Full));
    }

    /**
     * Sistemin əsas rolları (`StaffRole` enum-unun açarları). Kod bildiriş
     * alıcılarını, layihə rəhbəri siyahılarını və sahibkar yoxlamalarını bu
     * açarlarla tapır — ona görə onların açarı dəyişmir və sətir silinmir.
     * UI-da bu fərq göstərilmir: hər rol sadəcə «rol»dur.
     */
    public function isBuiltIn(): bool
    {
        return StaffRole::tryFrom((string) $this->key) !== null;
    }

    /**
     * İşçinin `users.role` (baza rolu) sütununa yazılan dəyər.
     *
     * Əsas rolda açarın özüdür. Sonradan yaradılan rolda isə icazələrdən
     * çıxarılır — kodun enum-a baxan yerləri (bildiriş alıcıları, sahibkar
     * yoxlaması, layihə rəhbəri seçimi) rolun faktiki imkanına uyğun davransın:
     * Rəhbər paneli «Tam» olan rol idarəetməyə (Komanda/Rollar) artıq çıxış
     * verir, yəni sahibkar səviyyəlidir; ödənişlər «Tam» → mühasib və s.
     * Heç biri tutmursa ən az imtiyazlı baza (vizualizator) seçilir.
     */
    public function baseStaffRole(): StaffRole
    {
        if ($builtIn = StaffRole::tryFrom((string) $this->key)) {
            return $builtIn;
        }

        return match (true) {
            $this->level(Domain::OwnerDashboard)->atLeast(AccessLevel::Full) => StaffRole::Owner,
            $this->level(Domain::Payments)->atLeast(AccessLevel::Full) => StaffRole::Accountant,
            $this->level(Domain::Procurement)->atLeast(AccessLevel::Full) => StaffRole::Procurement,
            $this->level(Domain::Projects)->atLeast(AccessLevel::Full) => StaffRole::ProjectManager,
            $this->level(Domain::Brief)->atLeast(AccessLevel::Full) => StaffRole::Designer,
            default => StaffRole::Visualizer,
        };
    }

    /**
     * İcazələri dəyişən rolun daşıyıcılarında baza rolu yenidən çıxarılır
     * (əsas rollarda açar dəyişmir, ehtiyac yoxdur).
     */
    public function syncHolderBaseRoles(): void
    {
        if ($this->isBuiltIn()) {
            return;
        }

        User::withoutGlobalScopes()
            ->where('role_id', $this->getKey())
            ->update(['role' => $this->baseStaffRole()->value]);
    }

    /**
     * İşçiyə HƏQİQƏTƏN tətbiq olunan rol sətri (`AccessMatrix` də bunu işlədir).
     *
     * 1) `role_id` — işçiyə təyin olunmuş sətir;
     * 2) `role_id` boşdursa (kodla yaradılmış işçi) — `users.role` açarı üzrə.
     *
     * `role_id` doludur, amma sətir yoxdursa `null` qaytarılır və hüquq
     * BAĞLANIR (`AccessMatrix::resolve()`): əvvəl açar üzrə baza roluna
     * düşürdü, sonradan yaradılmış «Direktor» kimi rolda isə baza rolu
     * sahibkardır — itmiş rol tam hüquqa çevrilirdi.
     */
    public static function effectiveFor(User $user): ?self
    {
        if ($user->role_id) {
            return static::query()->whereKey($user->role_id)->first();
        }

        return $user->role !== null
            ? static::query()->where('key', $user->role->value)->first()
            : null;
    }

    /**
     * Silinməyə nə mane olur (UI aydın mesaj göstərir, düyməni gizlətmir).
     * `null` — silmək olar.
     */
    public function deletionBlocker(): ?string
    {
        if ($this->isBuiltIn()) {
            return 'Bu rol sistemin əsas rollarındandır — bildirişlər və layihə rəhbəri siyahıları ona bağlıdır, ona görə silinə bilməz. Adını və icazələrini dəyişə bilərsiniz.';
        }

        // İşçiyə təyin olunmuş rol: `deleting` qapısı səbəbi yazan xəta atır,
        // admin onu bildiriş kimi görür (AdminFriendlyErrors).
        return null;
    }

    /**
     * Yeni rolun texniki açarı addan yaranır — istifadəçi açarla işləmir.
     * Əsas rolların açarlarını və artıq mövcud olanları tutmur.
     */
    public static function generateKey(string $name): string
    {
        $base = Str::limit(Str::slug($name, '_'), 40, '') ?: 'rol';
        $taken = static::query()->pluck('key')
            ->merge(array_map(fn (StaffRole $r) => $r->value, StaffRole::cases()))
            ->all();

        $key = $base;
        for ($i = 2; in_array($key, $taken, true); $i++) {
            $key = $base.'_'.$i;
        }

        return $key;
    }

    public function level(Domain $domain): AccessLevel
    {
        $value = $this->levels[$domain->value] ?? 0;

        // `AccessMatrix::resolve()` ilə eyni qayda: bazadakı yad dəyər (əl ilə
        // redaktə, idxal, silinmiş səviyyə) icazəni BAĞLAMALIDIR, sorğunu
        // qırmamalıdır. `from()` belə halda ValueError atırdı.
        return AccessLevel::tryFrom((int) $value) ?? AccessLevel::None;
    }
}
