<?php

namespace App\Http\Controllers\Portal;

use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\ResolvesClientProjects;
use App\Models\ClientUser;
use App\Services\Portal\ClientMaterialCards;
use Illuminate\Support\Facades\Auth;

/**
 * Roomix-dəki «Stages» tabı: müştəri layihənin hansı mərhələdə olduğunu
 * ayrıca səhifədə görür.
 *
 * Mərhələlər əvvəl yalnız layihə icmalının altında bir siyahı idi — orada
 * məsul şəxs və faktiki tarixlər üçün yer yox idi, halbuki müştərinin ilk
 * sualı məhz «indi kim nə edir?» olur.
 */
class StageController extends Controller
{
    use ResolvesClientProjects;

    public function index(int $project)
    {
        $project = $this->clientProject($project);
        $this->markSectionSeen('stages', $project);

        // Məsul şəxs sətirdə göstərilir, ona görə əvvəlcədən yüklənir —
        // əks halda hər mərhələ üçün ayrıca sorğu gedərdi.
        //
        // «Materiallar — N» (TZ «Layihə naviqasiyası» §4): yalnız müştəriyə
        // DƏRC EDİLMİŞ materiallar sayılır — daxili material sayda da görünmür.
        $stages = $project->stages()
            ->with('responsible')
            ->withCount([
                'deliverables as published_materials_count' => fn ($query) => $query
                    ->where('project_id', $project->id)
                    ->whereNotNull('published_version_id'),
                // Ləğv edilmiş tapşırıq müştəri üçün iş deyil.
                'tasks as client_tasks_count' => fn ($query) => $query
                    ->where('status', '!=', TaskStatus::Cancelled->value),
            ])
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        return view('portal.stages', compact('project', 'stages'));
    }

    /**
     * Mərhələnin öz səhifəsi: məlumat, tapşırıqlar və müştəriyə dərc edilmiş
     * materialların faylları (bax / yüklə).
     *
     * Mərhələ yalnız müştərinin öz layihəsindən həll olunur — yad mərhələnin
     * id-si 404 verir. Tapşırığın təsviri QƏSDƏN göstərilmir: o, heyətin daxili
     * qeydidir (müştəri haqqında qeyd də ola bilər); müştəri adı, statusu,
     * son tarixi və məsul şəxsi görür.
     */
    public function show(int $project, int $stage, ClientMaterialCards $cards)
    {
        $project = $this->clientProject($project);
        $stage = $project->stages()->with('responsible')->findOrFail($stage);

        $tasks = $stage->tasks()
            ->with('assignee')
            ->where('status', '!=', TaskStatus::Cancelled->value)
            ->orderByRaw('case when status = ? then 1 else 0 end', [TaskStatus::Done->value])
            ->orderByRaw('deadline is null')
            ->orderBy('deadline')
            ->orderBy('id')
            ->get();

        // Yalnız dərc edilmiş versiyalar (daxili material burada da görünmür).
        $materials = $cards->cards($project, $stage);

        // Bildirişdən gəlinib — bu mərhələnin (və onun tapşırıqlarının)
        // bildirişləri oxunmuş sayılır, naviqasiyadakı rəqəm azalır.
        $user = Auth::guard('customer')->user();

        if ($user instanceof ClientUser) {
            $user->unreadNotifications()->where('data->stage_id', $stage->id)->update(['read_at' => now()]);
        }

        $this->markSectionSeen('stages', $project);

        return view('portal.stage', compact('project', 'stage', 'tasks', 'materials'));
    }
}
