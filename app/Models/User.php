<?php

namespace App\Models;

use App\Casts\SafeStaffRole;
use App\Enums\StaffRole;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name', 'email', 'password', 'phone', 'role', 'role_id', 'is_active', 'locale', 'avatar_path',
        'hourly_internal_cost', 'weekly_capacity_hours',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            // Enum cast-ının özü bazadakı yad sətirdə `ValueError` atır — yəni
            // köhnəlmiş və ya əl ilə redaktə edilmiş `role` dəyəri istifadəçiyə
            // icazə rəddi yox, 500 səhifəsi verirdi. `SafeStaffRole` belə dəyəri
            // `null` edir; rolsuz istifadəçi isə heç bir domendə heç nə görmür.
            'role' => SafeStaffRole::class,
            'is_active' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return (bool) $this->is_active;
    }

    protected static function booted(): void
    {
        static::updating(function (self $user): void {
            // The last active owner keeps the lights on: deactivating them leaves
            // a studio with nobody who can reach Komanda or Rollar, so nobody can
            // reactivate anyone. There is no way back without database access.
            $losingAccess = ($user->isDirty('is_active') && ! $user->is_active)
                || ($user->isDirty('role') && $user->getRawOriginal('role') === StaffRole::Owner->value);

            if ($losingAccess && $user->isLastActiveOwner()) {
                throw new \RuntimeException('Studiyanın son aktiv sahibkarını deaktiv etmək və ya rolunu dəyişmək olmaz.');
            }
        });

        static::deleting(function (self $user): void {
            if ($user->isLastActiveOwner()) {
                throw new \RuntimeException('Studiyanın son aktiv sahibkarını silmək olmaz.');
            }
        });
    }

    public function isLastActiveOwner(): bool
    {
        if ($this->getRawOriginal('role') !== StaffRole::Owner->value || ! $this->getRawOriginal('is_active')) {
            return false;
        }

        return static::query()
            ->where('role', StaffRole::Owner->value)
            ->where('is_active', true)
            ->whereKeyNot($this->getKey())
            ->doesntExist();
    }

    public function isOwner(): bool
    {
        return $this->role === StaffRole::Owner;
    }

    /**
     * The assigned DB role (Komanda → «Rol»). Access resolves from it via
     * `Role::effectiveFor()`; `users.role` is the derived base role the code
     * uses for notification recipients and owner checks.
     */
    public function customRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /** The role name shown in the UI — the same row access resolves from. */
    public function roleName(): string
    {
        return Role::effectiveFor($this)?->name ?? $this->role?->label() ?? '—';
    }

    public function responsibleClients(): HasMany
    {
        return $this->hasMany(Client::class, 'responsible_user_id');
    }

    public function managedProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'manager_user_id');
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_members')
            ->withPivot('project_role')
            ->withTimestamps();
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'assignee_user_id');
    }
}
