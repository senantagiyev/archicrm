<?php

namespace App\Policies;

use App\Models\ProcurementFileVersion;
use App\Models\User;

/**
 * Komplektasiya faylının versiyası — hüquq faylın özündən gəlir
 * ({@see ProcurementFilePolicy}). Versiya yalnız `ProcurementFileService`
 * ilə yaradılır; birbaşa redaktə/silmə yoxdur (tarixçə dəyişməzdir).
 */
class ProcurementFileVersionPolicy
{
    public function viewAny(User $user): bool
    {
        return app(ProcurementFilePolicy::class)->viewAny($user);
    }

    public function view(User $user, ProcurementFileVersion $version): bool
    {
        return $version->procurementFile !== null
            && app(ProcurementFilePolicy::class)->view($user, $version->procurementFile);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, ProcurementFileVersion $version): bool
    {
        return false;
    }

    public function delete(User $user, ProcurementFileVersion $version): bool
    {
        return false;
    }
}
