<?php

namespace App\Policies;

use App\Models\DiaryEntry;
use App\Models\PunchListIssue;
use App\Models\Supervision\SupervisionEntry;
use App\Models\User;

/**
 * Müəllif nəzarətinin vahid siyahısı yalnız oxunan görünüşdür: siyahını
 * görmək üçün iki növdən birini görmək kifayətdir (görə bilmədiyi növün
 * sətirləri `SupervisionRelationManager` sorğusunda kəsilir). Yazma bu
 * model üzərindən HEÇ VAXT getmir — hər əməliyyat əsl qeydin
 * (`DiaryEntry` / `PunchListIssue`) öz policy-si ilə yoxlanılır.
 */
class SupervisionEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('viewAny', DiaryEntry::class) || $user->can('viewAny', PunchListIssue::class);
    }

    public function view(User $user, SupervisionEntry $entry): bool
    {
        $subject = $entry->subject();

        return $subject !== null && $user->can('view', $subject);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, SupervisionEntry $entry): bool
    {
        return false;
    }

    public function delete(User $user, SupervisionEntry $entry): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
