<?php

namespace App\Filament\Pages;

use App\Enums\AccessLevel;
use App\Enums\ApprovalStatus;
use App\Enums\BriefStatus;
use App\Enums\Domain;
use App\Enums\PaymentStatus;
use App\Enums\ProjectStatus;
use App\Enums\StageStatus;
use App\Enums\TaskStatus;
use App\Filament\Pages\Concerns\ScopesToVisibleProjects;
use App\Filament\Resources\ApprovalResource;
use App\Filament\Resources\ExpenseResource;
use App\Filament\Resources\PaymentResource;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\RelationManagers\SupervisionRelationManager;
use App\Filament\Resources\TaskResource;
use App\Models\Approval;
use App\Models\Brief;
use App\Models\DeliverableVersion;
use App\Models\Expense;
use App\Models\Meeting;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\PunchListIssue;
use App\Models\Stage;
use App\Models\Task;
use App\Models\User;
use App\Services\Finance\FinanceSummary;
use App\Support\AccessMatrix;
use Carbon\CarbonInterface;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * «İcmal» — büronun gündəlik paneli (sahibkarın 2026-10-22 dizaynı,
 * docs/dashboard-dizayn.jpg): salamlama + «+ Layihə» / «+ Tapşırıq»,
 * «Diqqət tələb edir», «Aktiv layihələr», «Bu gün» (tapşırıqlar | görüşlər)
 * və «Maliyyə · Bu ay».
 *
 * Səhifə hamıya açıqdır (giriş buraya düşür), amma HƏR BLOK öz hüququ ilə
 * göstərilir və eyni «öz layihələrim» süzgəcindən keçir (ScopesToVisibleProjects —
 * «Diqqət tələb edir» ekranı ilə ortaq qayda). Hüququ olmayan blok render
 * olunmur, boş qutu kimi də görünmür.
 */
class Dashboard extends BaseDashboard
{
    use ScopesToVisibleProjects;

    /** «Diqqət tələb edir» blokunda göstərilən sətir sayı (say nişanı hamısını sayır). */
    private const ATTENTION_LIMIT = 6;

    private const PROJECTS_LIMIT = 5;

    private const TODAY_LIMIT = 8;

    private const MONTHS = ['', 'yanvar', 'fevral', 'mart', 'aprel', 'may', 'iyun', 'iyul', 'avqust', 'sentyabr', 'oktyabr', 'noyabr', 'dekabr'];

    private const MONTHS_SHORT = ['', 'yan', 'fev', 'mar', 'apr', 'may', 'iyn', 'iyl', 'avq', 'sen', 'okt', 'noy', 'dek'];

    private const WEEKDAYS = ['Bazar', 'Bazar ertəsi', 'Çərşənbə axşamı', 'Çərşənbə', 'Cümə axşamı', 'Cümə', 'Şənbə'];

    /** Mərhələ nişanlarının rəngləri — mərhələnin sırasına görə növbələşir (dizayndakı yaşıl/mavi/bənövşəyi). */
    private const STAGE_PILLS = [
        'bg-emerald-50 text-emerald-700 ring-emerald-600/15 dark:bg-emerald-400/10 dark:text-emerald-300',
        'bg-sky-50 text-sky-700 ring-sky-600/15 dark:bg-sky-400/10 dark:text-sky-300',
        'bg-violet-50 text-violet-700 ring-violet-600/15 dark:bg-violet-400/10 dark:text-violet-300',
        'bg-amber-50 text-amber-700 ring-amber-600/15 dark:bg-amber-400/10 dark:text-amber-300',
        'bg-teal-50 text-teal-700 ring-teal-600/15 dark:bg-teal-400/10 dark:text-teal-300',
    ];

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected static ?string $navigationLabel = 'İcmal';

    protected static ?string $title = 'İcmal';

    protected string $view = 'filament.pages.dashboard';

    /** @var array{items: array<int, array<string, mixed>>, count: int}|null */
    private ?array $attention = null;

    /**
     * Bir render ərzində policy cavabları: eyni tapşırıq həm «Bu gün»də
     * (dairə + ox), həm «Diqqət tələb edir»də soruşulur, «öz layihələri»
     * rolunda isə hər soruşma üzvlük sorğusudur.
     *
     * @var array<int, bool>
     */
    private array $taskUpdatable = [];

    /** @var array<int, bool> */
    private array $projectEditable = [];

    /** Hide the default page title — the view renders its own greeting. */
    public function getHeading(): string
    {
        return '';
    }

    /** No widget grid — the custom view renders everything. */
    public function getWidgets(): array
    {
        return [];
    }

    public function getColumns(): int|array
    {
        return 1;
    }

    // ── Başlıq ───────────────────────────────────────────────────────────────

    public function greetingName(): string
    {
        $name = trim((string) (auth()->user()?->name ?? ''));

        return $name !== '' ? explode(' ', $name)[0] : 'İstifadəçi';
    }

    /** «22 oktyabr 2026». */
    public function todayLabel(): string
    {
        $now = Carbon::now();

        return $now->day.' '.self::MONTHS[$now->month].' '.$now->year;
    }

    public function createProjectUrl(): ?string
    {
        return auth()->user()?->can('create', Project::class)
            ? ProjectResource::getUrl('create')
            : null;
    }

    public function createTaskUrl(): ?string
    {
        if (! auth()->user()?->can('create', Task::class)) {
            return null;
        }

        return TaskResource::getUrl(TaskResource::hasPage('create') ? 'create' : 'index');
    }

    // ── Diqqət tələb edir ────────────────────────────────────────────────────

    /**
     * Real məlumatdan qurulmuş «nəyə əl atmalıyam» siyahısı — «Diqqət tələb edir»
     * ekranının (Attention) qısa variantı. Hər mənbə öz policy-si ilə açılır:
     * dizayner ödəniş sətrini görmür, vizualizator razılaşdırmanı və s.
     * Qırmızı (gecikib) sətirlər narıncıdan (yaxınlaşır) öndədir.
     *
     * @return array{items: array<int, array{tone: string, project: ?string, title: string, description: string, action: string, url: ?string}>, count: int}
     */
    public function attention(): array
    {
        if ($this->attention !== null) {
            return $this->attention;
        }

        $user = auth()->user();

        if ($user === null) {
            return $this->attention = ['items' => [], 'count' => 0];
        }

        $sources = [
            $this->approvalRows($user),
            $this->overduePaymentRows($user),
            $this->stageRows($user),
            $this->overdueTaskRows($user),
            $this->briefRows($user),
            $this->punchIssueRows($user),
        ];

        $items = collect($sources)
            ->flatMap(fn (array $source) => $source['items'])
            ->sortBy(fn (array $row) => [$row['tone'] === 'danger' ? 0 : 1, $row['sort']])
            ->take(self::ATTENTION_LIMIT)
            ->values()
            ->all();

        return $this->attention = [
            'items' => $items,
            'count' => array_sum(array_column($sources, 'count')),
        ];
    }

    /** «Hamısına bax» — tam ekran yalnız Analitika hüququ olanlara açıqdır. */
    public function attentionPageUrl(): ?string
    {
        return Attention::canAccess() ? Attention::getUrl() : null;
    }

    /** Gecikmiş (görə bildiyim) tapşırıqların sayı. */
    public function overdueTaskCount(): int
    {
        $user = auth()->user();

        if ($user === null || ! $user->can('viewAny', Task::class)) {
            return 0;
        }

        return $this->overdueTasksQuery($user)->count();
    }

    // ── Aktiv layihələr ──────────────────────────────────────────────────────

    public function showsProjects(): bool
    {
        return (bool) auth()->user()?->can('viewAny', Project::class);
    }

    /**
     * Aktiv layihələr — ən yaxın təhvil tarixi öncə. «Öz layihələri» rolu yalnız
     * menecer/üzv olduğu layihəni görür.
     *
     * @return Collection<int, Project>
     */
    public function activeProjects(): Collection
    {
        if (! $this->showsProjects()) {
            return collect();
        }

        return $this->scopeProjects(
            Project::query()
                ->where('status', ProjectStatus::Active->value)
                ->with([
                    'manager:id,name',
                    'stages:id,project_id,name,status,position,date_plan_end',
                ])
                ->withCount(['approvals as pending_approvals_count' => fn (Builder $query) => $query
                    ->where('status', ApprovalStatus::Pending->value)])
        )
            ->orderByRaw('deadline is null')
            ->orderBy('deadline')
            ->latest('id')
            ->limit(self::PROJECTS_LIMIT)
            ->get();
    }

    /**
     * Layihə kartına keçid — yalnız layihəni AÇA bilən üçün. ProjectResource-da
     * baxış səhifəsi yoxdur, «edit» isə Redaktə hüququ istəyir: mühasib
     * (Layihələr = Baxış) sətrə klikləyəndə 403 alırdı. Hüquq yoxdursa sətir
     * keçidsiz göstərilir (layihələr siyahısındakı kimi).
     */
    protected function projectUrl(?Project $project): ?string
    {
        if ($project === null) {
            return null;
        }

        $editable = $this->projectEditable[$project->getKey()] ??= ProjectResource::canEdit($project);

        return $editable ? ProjectResource::getUrl('edit', ['record' => $project]) : null;
    }

    /** Layihənin cari mərhələsi — sıra üzrə ilk bitməmiş, hamısı bitibsə sonuncu. */
    protected function currentStage(Project $project): ?Stage
    {
        return $project->stages->first(fn (Stage $stage) => $stage->status !== StageStatus::Done)
            ?? $project->stages->last();
    }

    protected function stagePillClasses(Project $project, Stage $stage): string
    {
        if ($stage->status === StageStatus::Overdue || ($stage->status !== StageStatus::Done && $stage->date_plan_end?->lt(today()))) {
            return 'bg-red-50 text-red-700 ring-red-600/15 dark:bg-red-400/10 dark:text-red-300';
        }

        $index = (int) $project->stages->search(fn (Stage $s) => $s->is($stage));

        return self::STAGE_PILLS[$index % count(self::STAGE_PILLS)];
    }

    /** Ad altındakı qısa vəziyyət sətri. */
    protected function projectStatusLine(Project $project): string
    {
        if ((int) $project->pending_approvals_count > 0) {
            return 'Müştərinin cavabı gözlənilir';
        }

        $stage = $this->currentStage($project);

        return $stage
            ? $stage->status->label().' · hazırlıq '.(int) $project->readiness.'%'
            : 'Hazırlıq '.(int) $project->readiness.'%';
    }

    /**
     * Layihənin örtük şəkli: material kartlarındakı ən son şəkil, yoxdursa
     * köhnə «Fayllar»dakı şəkil. Fayl yalnız avtorizasiyalı marşrutla verilir
     * (policy yenidən yoxlanır); hüquq yoxdursa neytral yer tutucu göstərilir.
     *
     * @param  Collection<int, Project>  $projects
     * @return array<int, string> project_id => şəkil URL-i
     */
    protected function projectThumbnails(Collection $projects): array
    {
        $user = auth()->user();
        // `pluck`, `modelKeys` yox: filtrdən sonra kolleksiya adi Support
        // Collection ola bilir və `modelKeys()` 500 verirdi (bəzi rollarda).
        $ids = $projects->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        if ($user === null || $ids === []) {
            return [];
        }

        $thumbs = [];
        $imageLike = function (Builder $query, string $column): void {
            $query->where(function (Builder $q) use ($column): void {
                foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
                    $q->orWhereRaw('lower('.$column.') like ?', ['%.'.$ext]);
                }
            });
        };

        if ($user->can('viewAny', DeliverableVersion::class)) {
            DeliverableVersion::query()
                ->whereHas('deliverable', fn (Builder $query) => $query->whereIn('project_id', $ids))
                ->tap(fn (Builder $query) => $imageLike($query, 'file_path'))
                ->with('deliverable:id,project_id')
                ->latest('id')
                ->limit(100)
                ->get(['id', 'deliverable_id', 'file_path'])
                ->each(function (DeliverableVersion $version) use (&$thumbs): void {
                    $projectId = (int) $version->deliverable?->project_id;
                    $thumbs[$projectId] ??= route('materials.download', ['version' => $version->id, 'index' => 0]);
                });
        }

        $missing = array_values(array_diff($ids, array_keys($thumbs)));

        if ($missing !== [] && $user->can('viewAny', ProjectFile::class)) {
            ProjectFile::query()
                ->whereIn('project_id', $missing)
                ->notMigrated()
                ->tap(fn (Builder $query) => $imageLike($query, 'file_path'))
                ->latest('id')
                ->limit(100)
                ->get(['id', 'project_id', 'file_path'])
                ->each(function (ProjectFile $file) use (&$thumbs): void {
                    $thumbs[(int) $file->project_id] ??= route('files.download', $file);
                });
        }

        return $thumbs;
    }

    /** @return array{label: string, tone: string} tone: danger | warning | normal | muted */
    protected function deadlineInfo(?CarbonInterface $date): array
    {
        if ($date === null) {
            return ['label' => '—', 'tone' => 'muted'];
        }

        $days = (int) today()->diffInDays($date->copy()->startOfDay(), false);

        return [
            'label' => $this->shortDate($date),
            'tone' => match (true) {
                $days < 0 => 'danger',
                $days <= 3 => 'warning',
                default => 'normal',
            },
        ];
    }

    // ── Bu gün ───────────────────────────────────────────────────────────────

    public function showsTasks(): bool
    {
        return (bool) auth()->user()?->can('viewAny', Task::class);
    }

    public function showsMeetings(): bool
    {
        return (bool) auth()->user()?->can('viewAny', Meeting::class);
    }

    /**
     * Bu günə (və gecikmiş) bitməmiş tapşırıqlar. Görünürlük TaskResource-un
     * yeganə qaydasıdır: Tapşırıq domenində Tam olmayan işçi yalnız ona təyin
     * olunan / özünün yaratdığı tapşırığı görür.
     *
     * @return Collection<int, Task>
     */
    public function todayTasks(): Collection
    {
        $user = auth()->user();

        if ($user === null || ! $this->showsTasks()) {
            return collect();
        }

        return TaskResource::scopeToVisibleTasks($this->scoped(
            Task::query()
                ->with(['project', 'assignee:id,name'])
                ->whereNotIn('status', [TaskStatus::Done->value, TaskStatus::Cancelled->value])
                ->whereNotNull('deadline')
                ->whereDate('deadline', '<=', today())
        ), $user)
            // Əvvəl BU GÜNÜN işləri, sonra gecikmişlər. Sadə `orderBy('deadline')`
            // ilə 8-dən çox köhnə gecikmiş tapşırıq olanda «Bu gün» tabında bu
            // günün heç bir tapşırığı görünmürdü (gecikmişlər onsuz da «Diqqət
            // tələb edir»dədir).
            ->orderByRaw('case when deadline < ? then 1 else 0 end', [today()->toDateString()])
            ->orderBy('deadline')
            ->orderBy('id')
            ->limit(self::TODAY_LIMIT)
            ->get();
    }

    protected function canComplete(Task $task): bool
    {
        return $this->taskUpdatable[$task->getKey()] ??= (bool) auth()->user()?->can('update', $task);
    }

    /**
     * Dairəyə toxunmaq tapşırığı bitirir. id Livewire-dan gəlir, ona görə
     * tapşırıq yalnız görünən toplumdan götürülür və policy yoxlanılır.
     */
    public function completeTask(int $taskId): void
    {
        $user = auth()->user();

        $task = $user === null ? null : TaskResource::scopeToVisibleTasks(
            $this->scoped(Task::query()->with('project')),
            $user,
        )->find($taskId);

        if ($task === null || ! $user->can('update', $task) || $task->status->isFinal()) {
            Notification::make()
                ->danger()
                ->title('Tapşırıq tamamlanmadı')
                ->body('Bu tapşırığı dəyişmək hüququnuz yoxdur və ya o artıq bağlanıb.')
                ->send();

            return;
        }

        $task->update(['status' => TaskStatus::Done]);

        Notification::make()
            ->success()
            ->title('Tapşırıq tamamlandı')
            ->body($task->title)
            ->send();
    }

    /** @return Collection<int, Meeting> */
    public function todayMeetings(): Collection
    {
        if (! $this->showsMeetings()) {
            return collect();
        }

        return $this->scoped(Meeting::query()->with('project:id,name'))
            ->whereBetween('starts_at', [today()->startOfDay(), today()->endOfDay()])
            ->orderBy('starts_at')
            ->limit(self::TODAY_LIMIT)
            ->get();
    }

    public function nextMeeting(): ?Meeting
    {
        if (! $this->showsMeetings()) {
            return null;
        }

        return $this->scoped(Meeting::query()->with('project:id,name'))
            ->where('starts_at', '>', now())
            ->orderBy('starts_at')
            ->first();
    }

    /** «Bu gün, 16:00» / «Sabah, 11:00» / «Bazar ertəsi, 11:00» / «3 noy, 11:00». */
    protected function meetingWhen(Meeting $meeting): string
    {
        $start = $meeting->starts_at;
        $days = (int) today()->diffInDays($start->copy()->startOfDay(), false);

        $day = match (true) {
            $days === 0 => 'Bu gün',
            $days === 1 => 'Sabah',
            $days > 1 && $days < 7 => self::WEEKDAYS[$start->dayOfWeek],
            default => $this->shortDate($start),
        };

        return $day.', '.$start->format('H:i');
    }

    /**
     * Görüşlərin iştirakçı adları — bir sorğu ilə (görüş başına sorğu yox).
     *
     * @param  Collection<int, Meeting>  $meetings
     * @return array<int, array<int, string>> meeting_id => adlar
     */
    protected function meetingParticipants(Collection $meetings): array
    {
        $ids = $meetings
            ->flatMap(fn (Meeting $m) => (array) ($m->participants ?? []))
            ->filter(fn ($value) => is_int($value) || ctype_digit((string) $value))
            ->map(fn ($value) => (int) $value)
            ->unique()
            ->values()
            ->all();

        $names = $ids === [] ? [] : User::query()->whereKey($ids)->pluck('name', 'id')->all();

        return $meetings->mapWithKeys(fn (Meeting $m) => [
            $m->id => collect((array) ($m->participants ?? []))
                ->map(fn ($value) => is_int($value) || ctype_digit((string) $value)
                    ? ($names[(int) $value] ?? null)
                    : (string) $value)
                ->filter()
                ->values()
                ->all(),
        ])->all();
    }

    public function calendarUrl(): ?string
    {
        return Calendar::canAccess() ? Calendar::getUrl() : null;
    }

    /**
     * Görüşün özünə keçid — Təqvimdə həmin görüşün modalı açılır (hüququ
     * yoxdursa forma yalnız oxunur). «Görüşlər» modulu silindiyi üçün görüş
     * yalnız Təqvimdən açılır.
     */
    protected function meetingLink(?Meeting $meeting): ?string
    {
        if (! Calendar::canAccess()) {
            return null;
        }

        return $meeting ? Calendar::meetingUrl($meeting) : Calendar::getUrl();
    }

    // ── Maliyyə · Bu ay ──────────────────────────────────────────────────────

    /**
     * Maliyyə kartları studiyanın ÜMUMİ rəqəmləridir (FinanceSummary layihə
     * üzrə süzmür), ona görə yalnız ödənişləri BÜTÜN layihələr üzrə görən rola
     * göstərilir: sahibkar, mühasib və ya belə qurulmuş xüsusi rol. Layihə
     * meneceri (Ödənişlər = Baxış, amma «öz layihələri») studiyanın gəlirini görmür.
     */
    public function showsFinance(): bool
    {
        $user = auth()->user();

        return $user !== null
            && AccessMatrix::allows($user, Domain::Payments, AccessLevel::View)
            && ! AccessMatrix::requiresOwnProject($user);
    }

    /**
     * @return array<int, array{key: string, label: string, value: string, tone: string, url: ?string}>
     */
    public function financeTiles(): array
    {
        if (! $this->showsFinance()) {
            return [];
        }

        $figures = app(FinanceSummary::class)->forMonth(now());
        $user = auth()->user();
        // Hər kart «Ödənişlər» siyahısını uyğun tabda açır (tab = effektiv status).
        $paymentsUrl = fn (string $tab): ?string => $user->can('viewAny', Payment::class)
            ? PaymentResource::getUrl('index', ['tab' => $tab])
            : null;
        $expensesUrl = $user->can('viewAny', Expense::class) ? ExpenseResource::getUrl('index') : null;

        return [
            ['key' => 'received', 'label' => 'Daxil olan ödənişlər', 'value' => $this->money($figures['received']), 'tone' => 'success', 'url' => $paymentsUrl(PaymentStatus::Paid->value)],
            ['key' => 'expected', 'label' => 'Gözlənilən ödənişlər', 'value' => $this->money($figures['expected']), 'tone' => 'neutral', 'url' => $paymentsUrl(PaymentStatus::Pending->value)],
            ['key' => 'overdue', 'label' => 'Gecikmiş ödənişlər', 'value' => $this->money($figures['overdue']), 'tone' => $figures['overdue'] > 0 ? 'danger' : 'neutral', 'url' => $paymentsUrl(PaymentStatus::Overdue->value)],
            ['key' => 'expenses', 'label' => 'Xərclər', 'value' => $this->money($figures['expenses']), 'tone' => 'neutral', 'url' => $expensesUrl],
        ];
    }

    // ── Köməkçilər (view) ────────────────────────────────────────────────────
    // Model qəbul edən köməkçilər QƏSDƏN `protected`-dir: Livewire public metodu
    // brauzerdən çağırmağa imkan verir, id-ni modelə özü bağlayır və nəticəni
    // geri qaytarır — `currentStage(<yad layihə>)` üzvü olmadığım layihənin
    // mərhələsini oxuyardı. Blade onları komponentin öz kontekstində çağırır.

    /** «Lala Abbasova» → «LA», «Camilə» → «Ca». */
    protected function initials(?string $name): string
    {
        $parts = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($parts === []) {
            return '?';
        }

        if (count($parts) === 1) {
            return mb_strtoupper(mb_substr($parts[0], 0, 1)).mb_substr($parts[0], 1, 1);
        }

        return mb_strtoupper(mb_substr($parts[0], 0, 1).mb_substr($parts[1], 0, 1));
    }

    protected function shortDate(CarbonInterface $date): string
    {
        return $date->day.' '.self::MONTHS_SHORT[$date->month];
    }

    protected function money(float $amount): string
    {
        $decimals = fmod($amount, 1.0) === 0.0 ? 0 : 2;

        return number_format($amount, $decimals, '.', ' ').' ₼';
    }

    /**
     * Mənə təyin olunan, hələ həll edilməmiş Punch List qüsurları («Diqqət
     * tələb edir» sətirləri kimi göstərilir).
     *
     * @return Collection<int, PunchListIssue>
     */
    public function myPunchIssues(): Collection
    {
        $user = auth()->user();

        if ($user === null || ! $user->can('viewAny', PunchListIssue::class)) {
            return collect();
        }

        return $this->myPunchIssuesQuery($user)
            ->with('project')
            // Tarixi olanlar öncə: sadə orderBy NULL-ları başa qoyardı.
            ->orderByRaw('due_date is null')
            ->orderBy('due_date')
            ->limit(self::ATTENTION_LIMIT)
            ->get();
    }

    private function myPunchIssuesQuery(User $user): Builder
    {
        return $this->scoped(
            PunchListIssue::query()
                ->where('responsible_user_id', $user->id)
                ->unresolved()
        );
    }

    // ── «Diqqət tələb edir» mənbələri ────────────────────────────────────────

    /** @return array{items: array<int, array<string, mixed>>, count: int} */
    private function approvalRows(User $user): array
    {
        if (! $user->can('viewAny', Approval::class)) {
            return ['items' => [], 'count' => 0];
        }

        $query = fn (): Builder => $this->scoped(
            Approval::query()->where('status', ApprovalStatus::Pending->value)
        );

        // Layihəni aça bilməyən (mühasib) «Razılaşdırmalar» siyahısına gedir.
        $fallbackUrl = ApprovalResource::canViewAny() ? ApprovalResource::getUrl('index') : null;

        $items = $query()
            ->with(['project:id,name,manager_user_id', 'approvable'])
            ->orderByRaw('respond_by is null')
            ->orderBy('respond_by')
            ->orderBy('created_at')
            ->limit(self::ATTENTION_LIMIT)
            ->get()
            ->map(function (Approval $approval) use ($fallbackUrl): array {
                $days = $approval->daysWaiting();
                $overdue = $approval->isOverdue();

                return [
                    'tone' => $overdue ? 'danger' : 'warning',
                    'project' => $approval->project?->name,
                    'title' => $approval->subjectLabel(),
                    'description' => $overdue
                        // «0 gündür» oxunmur — bu gün göndərilibsə belə yazılır.
                        ? 'Müştərinin cavab müddəti keçib — '.($days > 0 ? $days.' gündür rəy gözlənilir.' : 'bu gün göndərilib, rəy gözlənilir.')
                        : 'Müştərinin rəyi gözlənilir'.($days > 0 ? ' · '.$days.' gündür' : '').'.',
                    'action' => 'Rəyə bax',
                    'url' => $this->projectUrl($approval->project) ?? $fallbackUrl,
                    'sort' => $approval->respond_by?->timestamp ?? PHP_INT_MAX,
                ];
            })
            ->all();

        return ['items' => $items, 'count' => $query()->count()];
    }

    /** @return array{items: array<int, array<string, mixed>>, count: int} */
    private function overduePaymentRows(User $user): array
    {
        if (! $user->can('viewAny', Payment::class)) {
            return ['items' => [], 'count' => 0];
        }

        // Gecikmə TARİXDƏN hesablanır — «Maliyyə · Bu ay» kartı ilə eyni tərif
        // (FinanceSummary::overdueQuery), ona görə sətirlərin cəmi kartla üst-üstə düşür.
        $query = fn (): Builder => $this->scoped(FinanceSummary::overdueQuery(), includeArchived: true);

        $canEdit = PaymentResource::hasPage('edit');

        $items = $query()
            ->with('project')
            ->orderBy('due_date')
            ->limit(self::ATTENTION_LIMIT)
            ->get()
            ->map(function (Payment $payment) use ($user, $canEdit): array {
                $days = $payment->due_date ? (int) today()->diffInDays($payment->due_date, absolute: true) : null;

                return [
                    'tone' => 'danger',
                    'project' => $payment->project?->name,
                    'title' => $days ? 'Ödəniş '.$days.' gün gecikir' : 'Ödəniş gecikir',
                    'description' => 'Müştəri tərəfindən '.$this->money((float) $payment->amount).' ödənişi gecikib'
                        .($payment->title ? ' («'.$payment->title.'»)' : '').'.',
                    'action' => 'Ödənişə bax',
                    'url' => $canEdit && $user->can('update', $payment)
                        ? PaymentResource::getUrl('edit', ['record' => $payment])
                        : PaymentResource::getUrl('index'),
                    'sort' => $payment->due_date?->timestamp ?? 0,
                ];
            })
            ->all();

        return ['items' => $items, 'count' => $query()->count()];
    }

    /**
     * Mərhələlər: plan tarixi keçənlər (qırmızı) və bu gün / sabah bitənlər
     * (narıncı — «Sabah təqdimat»).
     *
     * @return array{items: array<int, array<string, mixed>>, count: int}
     */
    private function stageRows(User $user): array
    {
        if (! $user->can('viewAny', Stage::class)) {
            return ['items' => [], 'count' => 0];
        }

        $query = fn (): Builder => $this->scoped(
            Stage::query()
                ->where('status', '!=', StageStatus::Done->value)
                ->whereNotNull('date_plan_end')
                ->whereDate('date_plan_end', '<=', today()->addDay())
        );

        $items = $query()
            ->with('project:id,name,manager_user_id')
            ->orderBy('date_plan_end')
            ->limit(self::ATTENTION_LIMIT)
            ->get()
            ->map(function (Stage $stage): array {
                $days = (int) today()->diffInDays($stage->date_plan_end, false);
                $url = $this->projectUrl($stage->project);

                return match (true) {
                    $days < 0 => [
                        'tone' => 'danger',
                        'project' => $stage->project?->name,
                        'title' => $stage->name.' — '.abs($days).' gün gecikir',
                        'description' => 'Mərhələnin plan tarixi ('.$stage->date_plan_end->format('d.m.Y').') keçib, mərhələ hələ bağlanmayıb.',
                        'action' => 'Layihəni aç',
                        'url' => $url,
                        'sort' => $stage->date_plan_end->timestamp,
                    ],
                    default => [
                        'tone' => 'warning',
                        'project' => $stage->project?->name,
                        'title' => ($days === 0 ? 'Bu gün: ' : 'Sabah: ').$stage->name,
                        'description' => 'Mərhələnin son tarixi '.($days === 0 ? 'bu gündür' : 'sabahdır').'. Yekun yoxlama tələb olunur.',
                        'action' => 'Layihəni aç',
                        'url' => $url,
                        'sort' => $stage->date_plan_end->timestamp,
                    ],
                };
            })
            ->all();

        return ['items' => $items, 'count' => $query()->count()];
    }

    /** @return array{items: array<int, array<string, mixed>>, count: int} */
    private function overdueTaskRows(User $user): array
    {
        if (! $user->can('viewAny', Task::class)) {
            return ['items' => [], 'count' => 0];
        }

        $items = $this->overdueTasksQuery($user)
            ->with(['project', 'assignee:id,name'])
            ->orderBy('deadline')
            ->limit(self::ATTENTION_LIMIT)
            ->get()
            ->map(function (Task $task): array {
                $days = (int) today()->diffInDays($task->deadline, absolute: true);

                return [
                    'tone' => 'danger',
                    'project' => $task->project?->name,
                    'title' => $task->title,
                    'description' => 'Tapşırıq '.$days.' gün gecikir · '.($task->assignee?->name ?? 'təyinatsız').'.',
                    'action' => 'Tapşırığa bax',
                    'url' => $this->canComplete($task)
                        ? TaskResource::getUrl('edit', ['record' => $task])
                        : TaskResource::getUrl('index'),
                    'sort' => $task->deadline->timestamp,
                ];
            })
            ->all();

        return ['items' => $items, 'count' => $this->overdueTasksQuery($user)->count()];
    }

    /** @return array{items: array<int, array<string, mixed>>, count: int} */
    private function briefRows(User $user): array
    {
        if (! AccessMatrix::allows($user, Domain::Brief, AccessLevel::View)) {
            return ['items' => [], 'count' => 0];
        }

        // Yalnız «növbə studiyadadır» olanlar: müştəri brifi göndərib, baxış gözləyir.
        $query = fn (): Builder => $this->scoped(
            Brief::query()->where('status', BriefStatus::Submitted->value)
        );

        $items = $query()
            ->with('project:id,name')
            ->orderBy('submitted_at')
            ->limit(self::ATTENTION_LIMIT)
            ->get()
            ->map(fn (Brief $brief): array => [
                'tone' => 'warning',
                'project' => $brief->project?->name,
                'title' => 'Brif təqdim edilib',
                'description' => 'Müştəri brifi göndərib — dizaynerin baxışı gözlənilir.',
                'action' => 'Brifə bax',
                'url' => $brief->project_id
                    ? ProjectResource::getUrl('brief-review', ['record' => $brief->project_id, 'brief' => $brief->getKey()])
                    : null,
                'sort' => $brief->submitted_at?->timestamp ?? 0,
            ])
            ->all();

        return ['items' => $items, 'count' => $query()->count()];
    }

    /** @return array{items: array<int, array<string, mixed>>, count: int} */
    private function punchIssueRows(User $user): array
    {
        $issues = $this->myPunchIssues();

        $items = $issues->map(function (PunchListIssue $issue): array {
            $late = $issue->due_date !== null && $issue->due_date->lt(today());

            return [
                'tone' => $late ? 'danger' : 'warning',
                'project' => $issue->project?->name,
                'title' => $issue->title,
                'description' => 'Sizə təyin olunan qüsur'
                    .($issue->room ? ' · '.$issue->room : '')
                    .($issue->due_date ? ' · son tarix '.$issue->due_date->format('d.m.Y') : '').'.',
                'action' => 'Qüsura bax',
                'url' => $this->projectUrl($issue->project) !== null ? $this->punchListUrl($issue->project) : null,
                'sort' => $issue->due_date?->timestamp ?? PHP_INT_MAX,
            ];
        })->all();

        // Say nişanı HAMISINI sayır — əvvəl `count($items)` idi və 6-dan çox
        // qüsur olanda nişan (digər mənbələrdən fərqli olaraq) azaldılırdı.
        return ['items' => $items, 'count' => $items === [] ? 0 : $this->myPunchIssuesQuery($user)->count()];
    }

    private function punchListUrl(Project $project): string
    {
        return SupervisionRelationManager::urlFor($project);
    }

    private function overdueTasksQuery(User $user): Builder
    {
        return TaskResource::scopeToVisibleTasks($this->scoped(
            Task::query()
                ->whereNotIn('status', [TaskStatus::Done->value, TaskStatus::Cancelled->value])
                ->whereNotNull('deadline')
                ->whereDate('deadline', '<', today())
        ), $user);
    }
}
