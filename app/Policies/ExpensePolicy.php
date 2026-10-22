<?php

namespace App\Policies;

use App\Enums\AccessLevel;
use App\Enums\Domain;
use App\Models\Expense;
use App\Models\User;
use App\Support\AccessMatrix;

/**
 * Ofis xərcləri (2026-10-22): xərc layihəyə bağlı deyil, ona görə layihə
 * üzvlüyü yoxlanılmır — mühasibatlıq domeni (Domain::Payments) həll edir.
 *
 * «Yalnız öz layihələri» qaydası ilə işləyən rollar (layihə meneceri, dizayner,
 * …) ofis xərclərini GÖRMÜR: onların Ödənişlər icazəsi öz layihələri üzrədir,
 * icarə və əmək haqqı isə heç bir layihəyə aid deyil. Əvvəl menecer yalnız öz
 * layihəsinə bağlanmış xərcləri görürdü — bağlantı silindikdən sonra eyni
 * məhdudiyyətin yeganə məntiqi davamı budur.
 */
class ExpensePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->officeLevel($user, AccessLevel::View);
    }

    public function view(User $user, Expense $expense): bool
    {
        return $this->officeLevel($user, AccessLevel::View);
    }

    public function create(User $user): bool
    {
        return $this->officeLevel($user, AccessLevel::Edit);
    }

    public function update(User $user, Expense $expense): bool
    {
        return $this->officeLevel($user, AccessLevel::Edit);
    }

    public function delete(User $user, Expense $expense): bool
    {
        return $this->officeLevel($user, AccessLevel::Full);
    }

    public function restore(User $user, Expense $expense): bool
    {
        return $this->delete($user, $expense);
    }

    public function forceDelete(User $user, Expense $expense): bool
    {
        return false;
    }

    private function officeLevel(User $user, AccessLevel $minimum): bool
    {
        return AccessMatrix::allows($user, Domain::Payments, $minimum)
            && ! AccessMatrix::requiresOwnProject($user);
    }
}
