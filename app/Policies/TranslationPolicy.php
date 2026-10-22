<?php

namespace App\Policies;

use App\Enums\AccessLevel;
use App\Enums\Domain;
use App\Models\Translation;
use App\Models\User;
use App\Support\AccessMatrix;

/**
 * UI sətirləri bütün sistemə aiddir — idarəetmə hüququdur (Komanda/Rollar ilə
 * eyni qayda: `Rəhbər paneli = Tam`, daxili matrisdə yalnız sahibkar).
 */
class TranslationPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->governs($user);
    }

    public function view(User $user, Translation $translation): bool
    {
        return $this->governs($user);
    }

    public function create(User $user): bool
    {
        return $this->governs($user);
    }

    public function update(User $user, Translation $translation): bool
    {
        return $this->governs($user);
    }

    public function delete(User $user, Translation $translation): bool
    {
        return $this->governs($user);
    }

    public function restore(User $user, Translation $translation): bool
    {
        return false;
    }

    public function forceDelete(User $user, Translation $translation): bool
    {
        return false;
    }

    public static function governs(?User $user): bool
    {
        return $user !== null && AccessMatrix::allows($user, Domain::OwnerDashboard, AccessLevel::Full);
    }
}
