<?php

namespace App\Services\Portal;

use App\Enums\ApprovalStatus;
use App\Enums\BriefStatus;
use App\Enums\FileVisibility;
use App\Enums\ProjectStatus;
use App\Models\Approval;
use App\Models\Brief;
use App\Models\ClientUser;
use App\Models\Deliverable;
use App\Models\DiaryEntry;
use App\Models\Document;
use App\Models\ProcurementFile;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\Setting;
use App\Models\Stage;
use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Spatie\Activitylog\Models\Activity;
use WeakMap;

/**
 * Portal naviqasiyasındakı rəqəm nişanları (sahibkar, 2026-10-22: «müştəri
 * bilsin ki yeni nəsə gəlib — məsələn Sənədlər 3»).
 *
 * İki növ nişan var:
 *
 * GÖZLƏYƏN (əməliyyat tələb edir, baxmaqla sönmür — müştəri qərar verəndə sönür):
 *  - Razılaşdırmalar — müştərinin layihələrində cavab gözləyən (`pending`) razılaşdırmalar;
 *  - Bildirişlər     — oxunmamış bildirişlər (`notifications.read_at` boş);
 *  - Brif            — təqdim edilmiş, doldurulmalı / dəqiqləşdirilməli briflər;
 *  - İcmal           — «Sizdən gözlənilən əməliyyatlar» = razılaşdırmalar + briflər
 *                      ({@see ClientOverviewService::pendingActions()} ilə eyni mənbə).
 *
 * YENİ (bölmə SON AÇILANDAN sonra müştəriyə açılanlar; bölmə açılanda sönür —
 * {@see self::markSeen()}, `portal_section_views`):
 *  - Sənədlər (qlobal) — müştəriyə görünən sənədlər: yeni yaradılmış və ya
 *                        görünürlüyü sonradan açılmış (activity log `visible_to_client`);
 *  - Fayllar           — dərc edilmiş materiallar (activity log `published_version_id`
 *                        dəyişib — yeni versiyanın dərci də sayılır) + köhnə paylaşılan fayllar;
 *  - Komplektasiya     — müştəriyə göndərilmiş fayllar (göndərilmiş versiyanın `sent_at`);
 *  - Mərhələlər        — statusu dəyişmiş mərhələlər (activity log `status`; müştərinin
 *                        öz qərarı ilə dəyişən status sayılmır);
 *  - Müəllif nəzarəti  — dərc edilmiş səfər / hesabatlar (`published_at`).
 *  - Layihələrim       — yuxarıdakı dörd «yeni» bölmədən ən azı birində nişan olan
 *                        layihələrin sayı. Gözləyən razılaşdırma/brif bura QATILMIR —
 *                        onun öz nişanı (Razılaşdırmalar, İcmal) var və baxmaqla sönmür;
 *                        qatılsaydı «Layihələrim» qərar verilənə qədər yanılı qalardı.
 *
 * Bölmə heç açılmayıbsa başlanğıc portal hesabının yaradılma anıdır: hesab
 * açılandan sonra paylaşılan hər şey ilk baxışa qədər «yeni»dir.
 *
 * Heç vaxt sayılmayanlar: qaralama layihələr (`ResolvesClientProjects` ilə eyni
 * qayda), ARXİV layihələr (orada yazma bağlıdır, «yeni» siqnalı mənasızdır), yad
 * müştərinin layihələri, dərc edilməmiş materiallar / göndərilməmiş versiyalar,
 * daxili sənədlər, dərc edilməmiş gündəlik qeydləri.
 *
 * Bütün nişanlar bir sorğu üçün ~10 aqreqat sorğu ilə hesablanır (layihə sayından
 * asılı deyil) və CARİ HTTP sorğusu + istifadəçi üzrə yaddaşda saxlanılır
 * (`WeakMap` sorğu obyektinə bağlıdır — eyni prosesdə növbəti sorğu, məs.
 * testlərdə, köhnə rəqəmi görmür; konteynerdə də `scoped`-dur).
 */
class PortalBadges
{
    /** Açılanda «görüldü» qeyd olunan bölmələr. `documents` qlobaldır (layihəsiz). */
    public const SEEN_SECTIONS = ['documents', 'stages', 'files', 'procurement', 'diary'];

    /** «Yeni» elementli layihə bölmələri (Layihələrim və layihə kartı bunları cəmləyir). */
    public const NEW_PROJECT_SECTIONS = ['stages', 'files', 'procurement', 'diary'];

    /** Bundan böyük rəqəm «9+» kimi göstərilir. */
    public const CAP = 9;

    private const TABLE = 'portal_section_views';

    /** @var WeakMap<Request, array<int, array{nav: array<string, int>, projects: array<int, array<string, int>>}>> */
    private WeakMap $memo;

    public function __construct()
    {
        $this->memo = new WeakMap;
    }

    /**
     * @return array{nav: array<string, int>, projects: array<int, array<string, int>>}
     */
    public function for(ClientUser $user): array
    {
        $request = request();
        $cached = $this->memo[$request] ?? [];

        if (! array_key_exists($user->getKey(), $cached)) {
            $cached[$user->getKey()] = $this->compute($user);
            $this->memo[$request] = $cached;
        }

        return $cached[$user->getKey()];
    }

    /** @return array<string, int> Sol panelin açarları (`projects`, `approvals` …) üzrə. */
    public function nav(ClientUser $user): array
    {
        return $this->for($user)['nav'];
    }

    /** @return array<string, int> {@see ProjectSections::ORDER} açarları üzrə. */
    public function project(ClientUser $user, int $projectId): array
    {
        return $this->for($user)['projects'][$projectId] ?? array_fill_keys(ProjectSections::ORDER, 0);
    }

    /** Layihədə son baxışdan sonra açılan elementlərin cəmi (layihə kartı üçün). */
    public function projectNewItems(ClientUser $user, int $projectId): int
    {
        return self::newItems($this->project($user, $projectId));
    }

    /** @param  array<string, int>  $counts */
    private static function newItems(array $counts): int
    {
        return array_sum(array_intersect_key($counts, array_flip(self::NEW_PROJECT_SECTIONS)));
    }

    /**
     * Müştəri bölməni açdı — o ana qədər görünənlər artıq «yeni» deyil.
     * Səhifəni render edən controller çağırır (nişan həmin səhifədə dərhal sönür).
     */
    public function markSeen(ClientUser $user, string $section, ?Project $project = null): void
    {
        if (! in_array($section, self::SEEN_SECTIONS, true)) {
            throw new InvalidArgumentException("Naməlum portal bölməsi: {$section}");
        }

        $now = now();

        if ($project === null) {
            // NULL unikal indeksdə toqquşmur — upsert hər dəfə yeni sətir yaradardı.
            $updated = DB::table(self::TABLE)
                ->where('client_user_id', $user->getKey())
                ->where('section', $section)
                ->whereNull('project_id')
                ->update(['last_seen_at' => $now, 'updated_at' => $now]);

            if ($updated === 0) {
                DB::table(self::TABLE)->insert([
                    'client_user_id' => $user->getKey(), 'section' => $section, 'project_id' => null,
                    'last_seen_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        } else {
            DB::table(self::TABLE)->upsert(
                [[
                    'client_user_id' => $user->getKey(), 'section' => $section, 'project_id' => $project->getKey(),
                    'last_seen_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ]],
                ['client_user_id', 'section', 'project_id'],
                ['last_seen_at', 'updated_at'],
            );
        }

        unset($this->memo[request()]);
    }

    /** Göstəriləcək mətn: 0 → null (nişan render olunmur), 10+ → «9+». */
    public static function label(int $count): ?string
    {
        if ($count <= 0) {
            return null;
        }

        return $count > self::CAP ? self::CAP.'+' : (string) $count;
    }

    /**
     * @return array{nav: array<string, int>, projects: array<int, array<string, int>>}
     */
    private function compute(ClientUser $user): array
    {
        $nav = ['projects' => 0, 'approvals' => 0, 'documents' => 0, 'notifications' => 0, 'profile' => 0];

        $nav['notifications'] = $user->unreadNotifications()->count();

        $client = $user->client;

        if ($client === null) {
            return ['nav' => $nav, 'projects' => []];
        }

        $projectIds = $client->projects()
            ->whereNotIn('status', [ProjectStatus::Draft->value, ProjectStatus::Archived->value])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($projectIds === []) {
            return ['nav' => $nav, 'projects' => []];
        }

        $baseline = $this->baselineFor($user);

        $approvals = Approval::query()
            ->whereIn('project_id', $projectIds)
            ->where('status', ApprovalStatus::Pending->value)
            ->groupBy('project_id')
            ->selectRaw('project_id, count(*) as aggregate')
            ->pluck('aggregate', 'project_id');

        $briefs = Brief::query()
            ->whereIn('project_id', $projectIds)
            ->whereNotNull('presented_at')
            ->whereIn('status', [
                BriefStatus::Draft->value, BriefStatus::Sent->value,
                BriefStatus::InProgress->value, BriefStatus::NeedsClarification->value,
            ])
            ->groupBy('project_id')
            ->selectRaw('project_id, count(*) as aggregate')
            ->pluck('aggregate', 'project_id');

        $sections = [
            'stages' => $this->stageChanges($user, $projectIds, $baseline),
            'files' => $this->publishedMaterials($user, $projectIds, $baseline),
            'procurement' => $this->sentProcurementFiles($user, $projectIds, $baseline),
            'diary' => $this->publishedDiaryEntries($user, $projectIds, $baseline),
        ];

        $legacyFiles = $this->sharedLegacyFiles($user, $projectIds, $baseline);

        $projects = [];

        foreach ($projectIds as $id) {
            $approvalCount = (int) ($approvals[$id] ?? 0);
            $briefCount = (int) ($briefs[$id] ?? 0);

            $projects[$id] = [
                'overview' => $approvalCount + $briefCount,
                'brief' => $briefCount,
                'stages' => (int) ($sections['stages'][$id] ?? 0),
                'files' => (int) ($sections['files'][$id] ?? 0) + (int) ($legacyFiles[$id] ?? 0),
                'procurement' => (int) ($sections['procurement'][$id] ?? 0),
                'diary' => (int) ($sections['diary'][$id] ?? 0),
            ];

            $nav['approvals'] += $approvalCount;
        }

        $nav['projects'] = collect($projects)->filter(fn (array $counts) => self::newItems($counts) > 0)->count();
        $nav['documents'] = $this->newDocuments($user, $projectIds, $baseline);

        return ['nav' => $nav, 'projects' => $projects];
    }

    /** Ayar açarı: nişanlar bu andan sayılır (köçürmə deploy anını yazır). */
    public const SINCE_SETTING = 'portal_badges_since';

    /**
     * Bölməni heç açmamış müştəri üçün «yeni»nin başlanğıcı: hesabın yaranma
     * anı, amma nişanların işə düşdüyü andan (deploy) əvvəl yox. Əks halda
     * köhnə müştəri deploy-dan sonra illərlə paylaşılan HƏR ŞEYİ «yeni» görərdi.
     */
    private function baselineFor(ClientUser $user): string
    {
        $created = $user->created_at ?? now()->subYears(50);
        $since = Setting::getRaw(self::SINCE_SETTING);
        $baseline = filled($since) ? max($created, Carbon::parse($since)) : $created;

        return $baseline->format('Y-m-d H:i:s');
    }

    // ── «Yeni» sayğacları ───────────────────────────────────────────────────

    /**
     * @param  list<int>  $projectIds
     * @return array<int, int>
     */
    private function publishedMaterials(ClientUser $user, array $projectIds, string $baseline): array
    {
        $query = DB::table('deliverables as d')
            ->join($this->activityTable().' as a', fn (JoinClause $join) => $join
                ->on('a.subject_id', '=', 'd.id')
                ->where('a.subject_type', (new Deliverable)->getMorphClass()))
            ->whereIn('d.project_id', $projectIds)
            ->whereNull('d.deleted_at')
            // Yalnız HAZIRDA dərc edilmiş material: dərcdən çıxarılan sayılmır.
            ->whereNotNull('d.published_version_id')
            ->whereIn('a.event', ['created', 'updated'])
            ->whereNotNull('a.properties->attributes->published_version_id');

        return $this->countSinceLastSeen($query, $user, 'files', 'd.project_id', 'a.created_at', 'd.id', $baseline);
    }

    /**
     * Köçürülməmiş köhnə paylaşılan fayllar — «Fayllar» səhifəsi onları da göstərir.
     *
     * @param  list<int>  $projectIds
     * @return array<int, int>
     */
    private function sharedLegacyFiles(ClientUser $user, array $projectIds, string $baseline): array
    {
        $query = DB::table((new ProjectFile)->getTable().' as f')
            ->whereIn('f.project_id', $projectIds)
            ->whereNull('f.migrated_deliverable_id')
            ->whereIn('f.visibility', FileVisibility::clientVisible());

        return $this->countSinceLastSeen($query, $user, 'files', 'f.project_id', 'f.created_at', 'f.id', $baseline);
    }

    /**
     * @param  list<int>  $projectIds
     * @return array<int, int>
     */
    private function sentProcurementFiles(ClientUser $user, array $projectIds, string $baseline): array
    {
        // Müştəri yalnız göndərilmiş versiyanı görür; yeni versiyanın göndərilməsi
        // də «yeni»dir (`sent_at` versiyadadır). Göndərilməmiş qaralama yoxdur.
        $query = DB::table((new ProcurementFile)->getTable().' as pf')
            ->join('procurement_file_versions as pv', 'pv.id', '=', 'pf.sent_version_id')
            ->whereIn('pf.project_id', $projectIds)
            ->whereNotNull('pv.sent_at');

        return $this->countSinceLastSeen($query, $user, 'procurement', 'pf.project_id', 'pv.sent_at', 'pf.id', $baseline);
    }

    /**
     * @param  list<int>  $projectIds
     * @return array<int, int>
     */
    private function stageChanges(ClientUser $user, array $projectIds, string $baseline): array
    {
        $clientMorph = (new ClientUser)->getMorphClass();

        $query = DB::table((new Stage)->getTable().' as s')
            ->join($this->activityTable().' as a', fn (JoinClause $join) => $join
                ->on('a.subject_id', '=', 's.id')
                ->where('a.subject_type', (new Stage)->getMorphClass()))
            ->whereIn('s.project_id', $projectIds)
            // Yeni açılan mərhələ də «yeni»dir (2026-11-12) — əvvəl yalnız
            // status dəyişikliyi sayılırdı və təzə mərhələ nişansız qalırdı.
            ->whereIn('a.event', ['created', 'updated'])
            // `logOnlyDirty`: yeniləmədə açar yalnız status DƏYİŞƏNDƏ yazılır;
            // yaradılışda status həmişə jurnaldadır.
            ->whereNotNull('a.properties->attributes->status')
            // Müştərinin öz qərarının nəticəsi onun üçün «yeni» deyil.
            ->where(fn (Builder $q) => $q
                ->whereNull('a.causer_type')
                ->orWhere('a.causer_type', '!=', $clientMorph)
                ->orWhere('a.causer_id', '!=', $user->getKey()));

        return $this->countSinceLastSeen($query, $user, 'stages', 's.project_id', 'a.created_at', 's.id', $baseline);
    }

    /**
     * @param  list<int>  $projectIds
     * @return array<int, int>
     */
    private function publishedDiaryEntries(ClientUser $user, array $projectIds, string $baseline): array
    {
        $query = DB::table((new DiaryEntry)->getTable().' as e')
            ->whereIn('e.project_id', $projectIds)
            ->whereNotNull('e.published_at');

        return $this->countSinceLastSeen($query, $user, 'diary', 'e.project_id', 'e.published_at', 'e.id', $baseline);
    }

    /**
     * Qlobal «Sənədlər»: hub səhifəsinin siyahısı ilə eyni mənbə
     * ({@see Document::scopeVisibleToClient()}), son baxışdan sonra yaradılmış
     * və ya görünürlüyü sonradan açılmış sənədlər.
     *
     * @param  list<int>  $projectIds
     */
    private function newDocuments(ClientUser $user, array $projectIds, string $baseline): int
    {
        $seen = DB::table(self::TABLE)
            ->where('client_user_id', $user->getKey())
            ->where('section', 'documents')
            ->whereNull('project_id')
            ->max('last_seen_at') ?? $baseline;

        $seen = $seen instanceof DateTimeInterface ? $seen->format('Y-m-d H:i:s') : (string) $seen;

        $madeVisible = Activity::query()
            ->where('subject_type', (new Document)->getMorphClass())
            ->where('event', 'updated')
            ->whereNotNull('properties->attributes->visible_to_client')
            ->where('created_at', '>', $seen)
            ->select('subject_id');

        return Document::query()
            ->whereIn('project_id', $projectIds)
            ->visibleToClient()
            ->where(fn ($q) => $q->where('created_at', '>', $seen)->orWhereIn('id', $madeVisible))
            ->count();
    }

    /**
     * Layihə üzrə «son baxışdan sonra» sayı — bölmənin son baxış anı
     * `portal_section_views`-dən JOIN ilə gəlir (layihə başına sorğu yoxdur).
     *
     * @return array<int, int>
     */
    private function countSinceLastSeen(Builder $query, ClientUser $user, string $section, string $projectColumn, string $timestampColumn, string $keyColumn, string $baseline): array
    {
        return $query
            ->leftJoin(self::TABLE.' as v', fn (JoinClause $join) => $join
                ->on('v.project_id', '=', $projectColumn)
                ->where('v.client_user_id', $user->getKey())
                ->where('v.section', $section))
            ->whereRaw($this->wrap($timestampColumn).' > coalesce('.$this->wrap('v.last_seen_at').', ?)', [$baseline])
            ->groupBy($projectColumn)
            ->selectRaw($this->wrap($projectColumn).' as project_id, count(distinct '.$this->wrap($keyColumn).') as aggregate')
            ->pluck('aggregate', 'project_id')
            ->mapWithKeys(fn ($count, $projectId) => [(int) $projectId => (int) $count])
            ->all();
    }

    private function wrap(string $column): string
    {
        return DB::connection()->getQueryGrammar()->wrap($column);
    }

    private function activityTable(): string
    {
        return (new Activity)->getTable();
    }
}
