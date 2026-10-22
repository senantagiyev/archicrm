<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Models\Project;

/**
 * Köhnə «İradlar» RM-indən yalnız keçid köməkçisi qalıb. Sahibkar (2026-10-22,
 * bənd 8): səfərlər, hesabatlar və iradlar bir siyahıdır —
 * `SupervisionRelationManager`. Bu sinif artıq RelationManager DEYİL; köhnə
 * çağırışlar (dashboard) eyni «Müəllif nəzarəti» tabına düşsün deyə
 * saxlanılıb. Yeni kodda `SupervisionRelationManager::urlFor()` işlət.
 */
final class PunchListRelationManager
{
    public static function urlFor(Project $project): string
    {
        return SupervisionRelationManager::urlFor($project);
    }
}
