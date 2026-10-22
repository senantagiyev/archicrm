<?php

namespace App\Policies;

use App\Enums\AccessLevel;
use App\Enums\Domain;
use App\Models\BriefQuestion;
use App\Models\User;
use App\Support\AccessMatrix;

/**
 * Brif sualları: Brif = Baxış görür, Brif = Tam yaradır, dəyişir və silir —
 * sistem şablonunun sualları da (şablon birbaşa redaktə olunur, nüsxə yoxdur).
 * Konstruktor dəyişiklikləri `BriefBuilderService`-dən keçir və şablonu
 * seeder-dən ayırır. Sual layihəyə aid deyil, ona görə layihə üzvlüyü
 * yoxlanılmır.
 */
class BriefQuestionPolicy
{
    public function viewAny(User $user): bool
    {
        return AccessMatrix::allows($user, Domain::Brief, AccessLevel::View);
    }

    public function view(User $user, BriefQuestion $question): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, BriefQuestion $question): bool
    {
        return AccessMatrix::allows($user, Domain::Brief, AccessLevel::Full);
    }

    public function create(User $user): bool
    {
        return AccessMatrix::allows($user, Domain::Brief, AccessLevel::Full);
    }

    public function delete(User $user, BriefQuestion $question): bool
    {
        return AccessMatrix::allows($user, Domain::Brief, AccessLevel::Full);
    }

    public function restore(User $user, BriefQuestion $question): bool
    {
        return false;
    }

    public function forceDelete(User $user, BriefQuestion $question): bool
    {
        return false;
    }
}
