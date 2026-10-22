<?php

namespace App\Policies;

use App\Enums\AccessLevel;
use App\Enums\Domain;
use App\Models\Brief;
use App\Models\BriefTemplate;
use App\Models\User;
use App\Support\AccessMatrix;

/**
 * Brif şablonları: Brif = Baxış görür, Brif = Tam yaradır və redaktə edir.
 * Sistem şablonu da birbaşa redaktə olunur (nüsxə yoxdur) — dəyişiklik onu
 * seeder-dən ayırır (`BriefTemplate::markCustomized()`).
 */
class BriefTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return AccessMatrix::allows($user, Domain::Brief, AccessLevel::View);
    }

    public function view(User $user, BriefTemplate $template): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return AccessMatrix::allows($user, Domain::Brief, AccessLevel::Full);
    }

    public function update(User $user, BriefTemplate $template): bool
    {
        return AccessMatrix::allows($user, Domain::Brief, AccessLevel::Full);
    }

    /**
     * Silmək yalnız heç bir layihəyə göndərilməmiş fərdi brif üçün mümkündür.
     * `briefs.brief_template_id` `nullOnDelete`-dir: istifadə olunan şablon
     * silinsə, müştərinin cavabları yerində qalar, amma sualları itər — admin
     * cavabları oxuya bilməz. Sistem şablonu silinmir (seeder onu yenidən
     * yaradardı) — lazım deyilsə deaktiv edilir.
     */
    public function delete(User $user, BriefTemplate $template): bool
    {
        return $this->update($user, $template)
            && $template->isCustom()
            && Brief::withoutGlobalScopes()->where('brief_template_id', $template->id)->doesntExist();
    }

    public function restore(User $user, BriefTemplate $template): bool
    {
        return false;
    }

    public function forceDelete(User $user, BriefTemplate $template): bool
    {
        return false;
    }
}
