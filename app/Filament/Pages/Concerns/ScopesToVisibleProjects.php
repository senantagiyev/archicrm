<?php

namespace App\Filament\Pages\Concerns;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Support\AccessMatrix;
use Illuminate\Database\Eloquent\Builder;

/**
 * «Bu istifadəçi hansı layihələrin işini görür» — Dashboard və «Diqqət tələb
 * edir» ekranının ORTAQ qaydası (əvvəl hər iki səhifədə ayrıca kopyası vardı).
 *
 * Matrisin «öz layihələri» şərtidir (layihə meneceri, dizayner və s.).
 */
trait ScopesToVisibleProjects
{
    /** @var array<int, int>|null Görünən layihə id-ləri (null = məhdudiyyət yoxdur). */
    private ?array $visibleProjectIds = null;

    private bool $visibleProjectIdsResolved = false;

    /**
     * Layihəyə bağlı modelləri istifadəçinin görə bildiyi layihələrlə
     * məhdudlaşdırır. Layihənin özü də yaşayan və aktual olmalıdır:
     *  — layihə soft-delete olunur, mərhələ/tapşırıq/ödəniş isə yox — `whereHas`
     *    layihənin qlobal SoftDeletes skopunu işə salır;
     *  — arxiv statusu «bu layihə ilə daha işləmirik» deməkdir, onun gecikmiş işi
     *    «bu gün nəyə diqqət lazımdır» sualının cavabı deyil.
     *
     * `$includeArchived` PUL üçündür: arxiv layihənin ödənilməmiş borcu yenə
     * borcdur və FinanceSummary (dashboard-un «Gecikmiş ödənişlər» kartı) onu
     * sayır. Gecikmiş ödəniş sətirləri arxivi atanda say nişanı kartla üst-üstə
     * düşmürdü — kartda 2 000 ₼ borc var, «Diqqət tələb edir»də isə yox.
     */
    protected function scoped(Builder $query, bool $includeArchived = false): Builder
    {
        $ids = $this->accessibleProjectIds();

        if ($ids !== null) {
            $query->whereIn($query->qualifyColumn('project_id'), $ids);
        }

        if ($includeArchived) {
            return $query->whereHas('project');
        }

        return $query->whereHas('project', fn (Builder $project) => $project
            ->where('status', '!=', ProjectStatus::Archived->value));
    }

    /** Eyni məhdudiyyətin `projects` cədvəlinin öz üzərində variantı. */
    protected function scopeProjects(Builder $query): Builder
    {
        $ids = $this->accessibleProjectIds();

        return $ids === null ? $query : $query->whereKey($ids);
    }

    /**
     * @return array<int, int>|null null = bütün layihələr (sahibkar, mühasib)
     */
    protected function accessibleProjectIds(): ?array
    {
        // Bir səhifə açılışında bütün bloklar eyni siyahını soruşur — bir dəfə hesablanır.
        if ($this->visibleProjectIdsResolved) {
            return $this->visibleProjectIds;
        }

        $this->visibleProjectIdsResolved = true;
        $user = auth()->user();

        if ($user === null || ! AccessMatrix::requiresOwnProject($user)) {
            return $this->visibleProjectIds = null;
        }

        return $this->visibleProjectIds = Project::query()
            ->where(fn (Builder $q) => $q
                ->where('manager_user_id', $user->id)
                ->orWhereHas('members', fn (Builder $m) => $m->whereKey($user->id)))
            ->pluck('id')
            ->all();
    }
}
