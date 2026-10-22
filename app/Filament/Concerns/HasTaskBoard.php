<?php

namespace App\Filament\Concerns;

use App\Enums\TaskStatus;
use App\Filament\Resources\TaskResource;
use App\Models\Task;
use Illuminate\Support\Collection;

/**
 * «Tapşırıqlar» modulunun LÖVHƏ görünüşü (əvvəlki ayrıca «Tapşırıq planı»
 * səhifəsi, Roomix `/tasks` qarşılığı). Sahibkar (2026-10-22, bənd 7): plan və
 * siyahı BİR moduldur — lövhə `ListTasks` səhifəsinin içində «Siyahı | Lövhə»
 * keçidi ilə açılır. İş status sütunlarına yığılır ki, nəyin ilişdiyi bir
 * baxışda görünsün.
 *
 * Görünürlük siyahı ilə HƏRFƏN eynidir: `TaskResource::scopeToVisibleTasks()`.
 */
trait HasTaskBoard
{
    /** «mine» — yalnız mənim, «all» — bütün studiya. */
    public string $boardScope = 'all';

    /** @var array<string, Collection<int, Task>>|null Sorğu nəticəsinin sorğu-daxili keşi. */
    private ?array $boardGroups = null;

    /** Lövhənin sütunları; «Ləğv edilib» planlaşdırmaya aid deyil. */
    public function statuses(): array
    {
        return [TaskStatus::Todo, TaskStatus::InProgress, TaskStatus::Review, TaskStatus::Done];
    }

    /**
     * @return array<string, Collection<int, Task>> status dəyəri => tapşırıqlar
     */
    public function getGroupedTasks(): array
    {
        // Sütunlar və ümumi say eyni sorğudan oxunur — view bir neçə dəfə çağırır.
        if ($this->boardGroups !== null) {
            return $this->boardGroups;
        }

        $user = auth()->user();

        $query = Task::query()
            ->with(['project', 'assignee'])
            ->whereIn('status', array_map(fn (TaskStatus $s) => $s->value, $this->statuses()))
            // Tapşırıqlar soft-delete olunmur — silinmiş layihənin işi planda
            // diri qalmasın (`whereHas` layihənin SoftDeletes skopunu işə salır).
            ->whereHas('project');

        // Siyahıdakı ilə HƏRFƏN eyni məhdudiyyət.
        $query = TaskResource::scopeToVisibleTasks($query, $user);

        if ($this->boardScope === 'mine' && $user) {
            $query->where('assignee_user_id', $user->id);
        }

        // Son tarixi olmayanlar sona düşür — plan tarixlə oxunur.
        $tasks = $query
            ->orderByRaw('deadline is null')
            ->orderBy('deadline')
            ->orderByDesc('id')
            ->get();

        $grouped = [];

        foreach ($this->statuses() as $status) {
            $grouped[$status->value] = $tasks->where('status', $status)->values();
        }

        return $this->boardGroups = $grouped;
    }

    /** Filtr dəyişdikdə keş-edilmiş sorğu nəticəsi köhnəlir. */
    public function updatedBoardScope(): void
    {
        $this->boardGroups = null;
    }

    public function getTotalCount(): int
    {
        return collect($this->getGroupedTasks())->sum(fn (Collection $tasks) => $tasks->count());
    }

    /** Kartdan tapşırığın özünə keçid — yalnız redaktə hüququ olana. */
    public function boardTaskUrl(Task $task): ?string
    {
        return auth()->user()?->can('update', $task)
            ? TaskResource::getUrl('edit', ['record' => $task])
            : null;
    }
}
