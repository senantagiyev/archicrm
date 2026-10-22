<?php

namespace App\Models\Supervision;

use App\Enums\DiaryEntryKind;
use App\Enums\DiaryEntryStatus;
use App\Enums\PunchIssueStatus;
use App\Models\DiaryEntry;
use App\Models\Project;
use App\Models\PunchListIssue;
use App\Models\User;
use App\Policies\SupervisionEntryPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Müəllif nəzarətinin VAHİD siyahısı (sahibkar, 2026-10-22, bənd 8): səfərlər,
 * hesabatlar (`DiaryEntry`) və iradlar (`PunchListIssue`) bir xronologiyada.
 *
 * Yalnız oxunan «view model»dir — öz cədvəli yoxdur. Sorğu iki cədvəlin
 * `UNION ALL`-undan qurulur (`newModelQuery()`), hər sətir isə əsl qeydə
 * (`subject()`) bağlıdır; bütün yazma əməliyyatları o qeydin öz modeli və
 * policy-si ilə gedir. Daxili sorğular `Model::query()->toBase()` ilə
 * qurulur ki, həmin modellərin qlobal scope-ları (studiya) tətbiq olunsun.
 *
 * Açar (`uid`) iki növü toqquşdurmur: səfər/hesabat → `id * 2`, irad →
 * `id * 2 + 1` (sətir birləşdirmə SQL dialektləri arasında fərqlidir, ədəd yox).
 *
 * @property int $uid
 * @property string $type visit|report|issue
 */
#[UsePolicy(SupervisionEntryPolicy::class)]
class SupervisionEntry extends Model
{
    public const TYPE_VISIT = 'visit';

    public const TYPE_REPORT = 'report';

    public const TYPE_ISSUE = 'issue';

    protected $table = 'supervision_entries';

    protected $primaryKey = 'uid';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'uid' => 'integer',
            'occurred_on' => 'datetime',
            'published_at' => 'datetime',
            'due_date' => 'date',
            'created_at' => 'datetime',
            'photos' => 'array',
            'issues_count' => 'integer',
        ];
    }

    /** @return array<string, string> Növ süzgəci: value => label. */
    public static function typeOptions(): array
    {
        return [
            self::TYPE_VISIT => DiaryEntryKind::Visit->label(),
            self::TYPE_REPORT => DiaryEntryKind::Report->label(),
            self::TYPE_ISSUE => 'İrad',
        ];
    }

    /** Cədvəlin açarı: əsl qeyddən (testlər, keçidlər). */
    public static function keyFor(DiaryEntry|PunchListIssue $subject): int
    {
        return $subject instanceof PunchListIssue
            ? ((int) $subject->getKey()) * 2 + 1
            : ((int) $subject->getKey()) * 2;
    }

    public function newEloquentBuilder($query): SupervisionEntryBuilder
    {
        return new SupervisionEntryBuilder($query);
    }

    public function newModelQuery(): Builder
    {
        return parent::newModelQuery()->fromSub(static::unionQuery(), $this->getTable());
    }

    /** İki cədvəlin ortaq sütunlarla birləşməsi. */
    protected static function unionQuery(): QueryBuilder
    {
        $diary = DiaryEntry::query()
            ->toBase()
            ->select([
                DB::raw('diary_entries.id * 2 as uid'),
                DB::raw('diary_entries.kind as type'),
                'diary_entries.project_id',
                DB::raw('diary_entries.id as diary_entry_id'),
                DB::raw('null as issue_id'),
                DB::raw('diary_entries.body as title'),
                DB::raw('null as room'),
                'diary_entries.status',
                DB::raw('null as priority'),
                DB::raw('coalesce(diary_entries.visited_on, diary_entries.created_at) as occurred_on'),
                DB::raw('null as due_date'),
                'diary_entries.published_at',
                DB::raw('diary_entries.author_user_id as person_id'),
                DB::raw('null as responsible_user_id'),
                'diary_entries.photos',
                'diary_entries.created_at',
            ])
            ->selectSub(
                DB::table('punch_list_issues')->selectRaw('count(*)')->whereColumn('punch_list_issues.diary_entry_id', 'diary_entries.id'),
                'issues_count',
            );

        $issues = PunchListIssue::query()
            ->toBase()
            ->select([
                DB::raw('punch_list_issues.id * 2 + 1 as uid'),
                DB::raw("'".self::TYPE_ISSUE."' as type"),
                'punch_list_issues.project_id',
                DB::raw('null as diary_entry_id'),
                DB::raw('punch_list_issues.id as issue_id'),
                'punch_list_issues.title',
                'punch_list_issues.room',
                'punch_list_issues.status',
                'punch_list_issues.priority',
                DB::raw('punch_list_issues.created_at as occurred_on'),
                'punch_list_issues.due_date',
                DB::raw('null as published_at'),
                DB::raw('punch_list_issues.responsible_user_id as person_id'),
                'punch_list_issues.responsible_user_id',
                'punch_list_issues.photos',
                'punch_list_issues.created_at',
                DB::raw('0 as issues_count'),
            ]);

        return $diary->unionAll($issues);
    }

    public function isIssue(): bool
    {
        return $this->type === self::TYPE_ISSUE;
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function diaryEntry(): BelongsTo
    {
        return $this->belongsTo(DiaryEntry::class);
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(PunchListIssue::class, 'issue_id');
    }

    /** Səfər/hesabatda müəllif, iradda məsul şəxs. */
    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'person_id');
    }

    /** Əsl qeyd — yazma əməliyyatları və policy yoxlamaları onun üzərindədir. */
    public function subject(): DiaryEntry|PunchListIssue|null
    {
        return $this->isIssue() ? $this->issue : $this->diaryEntry;
    }

    public function typeLabel(): string
    {
        return self::typeOptions()[$this->type] ?? $this->type;
    }

    public function typeColor(): string
    {
        return match ($this->type) {
            self::TYPE_ISSUE => 'warning',
            default => DiaryEntryKind::tryFrom((string) $this->type)?->color() ?? 'gray',
        };
    }

    public function statusLabel(): string
    {
        return $this->isIssue()
            ? (PunchIssueStatus::tryFrom((string) $this->status)?->label() ?? (string) $this->status)
            : (DiaryEntryStatus::tryFrom((string) $this->status)?->label() ?? (string) $this->status);
    }

    public function statusColor(): string
    {
        return $this->isIssue()
            ? (PunchIssueStatus::tryFrom((string) $this->status)?->color() ?? 'gray')
            : (DiaryEntryStatus::tryFrom((string) $this->status)?->color() ?? 'gray');
    }

    /** Qırmızı müddət: həll olunmamış irad, müddəti keçib. */
    public function isOverdue(): bool
    {
        return $this->isIssue()
            && $this->due_date !== null
            && $this->due_date->isPast()
            && ! in_array(PunchIssueStatus::tryFrom((string) $this->status), PunchListIssue::RESOLVED_STATUSES, true);
    }

    /** @return list<string> */
    public function photoPaths(): array
    {
        return collect($this->photos ?? [])->filter(fn ($path) => is_string($path) && $path !== '')->values()->all();
    }
}
