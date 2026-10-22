<?php

namespace App\Policies;

use App\Enums\AccessLevel;
use App\Enums\Domain;
use App\Models\ProcurementFile;
use App\Models\User;
use App\Policies\Concerns\ScopesProjectDomain;

/**
 * Komplektasiya faylları — köhnə pozisiyalarla eyni domen (Procurement) və
 * layihə üzvlüyü qaydası. Göndərmək, sifariş/çatdırılma qeyd etmək, ləğv —
 * `update`; silmək yalnız heç vaxt göndərilməmiş qaralama üçün və Tam hüquqla.
 */
class ProcurementFilePolicy
{
    use ScopesProjectDomain;

    protected function domain(): Domain
    {
        return Domain::Procurement;
    }

    public function viewAny(User $user): bool
    {
        return $this->allowsAny($user, AccessLevel::View);
    }

    public function view(User $user, ProcurementFile $file): bool
    {
        return $this->allowsOn($user, $file->project, AccessLevel::View, $file->project_id);
    }

    public function create(User $user): bool
    {
        return $this->allowsAny($user, AccessLevel::Edit);
    }

    public function update(User $user, ProcurementFile $file): bool
    {
        return $this->allowsOn($user, $file->project, AccessLevel::Edit, $file->project_id);
    }

    public function delete(User $user, ProcurementFile $file): bool
    {
        if ($file->wasEverSent()) {
            return false;
        }

        return $this->allowsOn($user, $file->project, AccessLevel::Full, $file->project_id);
    }
}
