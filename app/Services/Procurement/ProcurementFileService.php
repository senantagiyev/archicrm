<?php

namespace App\Services\Procurement;

use App\Enums\ApprovalStatus;
use App\Enums\ProcurementFileStatus;
use App\Models\Approval;
use App\Models\ProcurementFile;
use App\Models\ProcurementFileVersion;
use App\Models\Project;
use App\Models\User;
use App\Rules\SafeUpload;
use App\Services\Approvals\ApprovalService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Fayl əsaslı komplektasiya (sahibkar, 2026-10-22, bənd 9) — tək giriş nöqtəsi.
 *
 * Müştəriyə göndəriş və müştərinin qərarı ümumi razılaşdırma mexanizmindən
 * keçir (`ApprovalService`): bildiriş (poçt xətası əməliyyatı sındırmır —
 * `notifySafely`), versiya sayğacı, köhnə cavabsız sorğunun əvəzlənməsi,
 * portalın «Sizdən gözlənilən» bloku və rədd zamanı məcburi şərh orada artıq
 * var. Statusun özü {@see ProcurementFile::applyApprovalStatus()} ilə yazılır.
 *
 * Fayllar `local` (qapalı) diskdədir: public disk URL-i yoxdur, hər yükləmə
 * policy (heyət) və ya müştəri sərhədi (portal) yoxlayan marşrutdan keçir.
 */
class ProcurementFileService
{
    public const DISK = 'local';

    public const DIRECTORY = 'procurement-files';

    public const ACCEPTED_MIMES = [
        'application/pdf',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'text/csv',
        'text/plain',
    ];

    /**
     * finfo-nun eyni formatlar üçün qaytara bildiyi alternativ tiplər: köhnə
     * libmagic xlsx-i `application/zip`, xls-i `application/CDFV2` /
     * `application/vnd.ms-office` kimi tanıyır. Bunlar yalnız genişlənmə ağ
     * siyahısı (xlsx/xls/csv/pdf) ilə BİRLİKDƏ qəbul olunur — `.zip` faylı keçmir.
     */
    public const DETECTED_MIME_ALIASES = [
        'application/zip',
        'application/vnd.ms-office',
        'application/CDFV2',
        'application/x-ole-storage',
    ];

    public const ACCEPTED_EXTENSIONS = ['xlsx', 'xls', 'csv', 'pdf'];

    public function __construct(private readonly ApprovalService $approvals) {}

    /** Filament `acceptedFileTypes()` siyahısı (server `mimetypes:` qaydası da budur). */
    public static function acceptedFileTypes(): array
    {
        return [...self::ACCEPTED_MIMES, ...self::DETECTED_MIME_ALIASES];
    }

    /**
     * Server tərəfli yükləmə qaydası: yalnız Excel/CSV/PDF — genişlənmə ağ
     * siyahısı + real MIME + məzmun yoxlaması (SafeUpload).
     */
    public static function uploadRule(): SafeUpload
    {
        return new SafeUpload(
            array_map('strtolower', self::acceptedFileTypes()),
            self::ACCEPTED_EXTENSIONS,
        );
    }

    /**
     * Yeni komplektasiya faylı (Qaralama) + v1.
     *
     * @param  array{title: string, note?: string|null, files: array<int, string>|string, file_names?: array<string, string>|null, change_note?: string|null}  $data
     */
    public function create(Project $project, array $data, User $user): ProcurementFile
    {
        return DB::transaction(function () use ($project, $data, $user): ProcurementFile {
            $file = ProcurementFile::create([
                'project_id' => $project->id,
                'title' => trim((string) $data['title']),
                'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
                'created_by_user_id' => $user->id,
            ]);

            $this->addVersion($file, $data['files'], $data['file_names'] ?? [], $user, $data['change_note'] ?? null);

            return $file->refresh();
        });
    }

    /**
     * Yeni versiya. Köhnə versiyalar qalır. Razılaşdırılmış / sifariş edilmiş /
     * çatdırılmış / ləğv edilmiş faylın versiyası dəyişmir — müştərinin təsdiq
     * etdiyi sənəd sonradan əvəzlənə bilməz.
     *
     * @param  array<int, string>|string  $paths
     * @param  array<string, string>|null  $names
     */
    public function addVersion(ProcurementFile $file, array|string $paths, ?array $names, User $user, ?string $changeNote = null): ProcurementFileVersion
    {
        if (! $file->status->acceptsNewVersion()) {
            throw new InvalidArgumentException('«'.$file->status->label().'» statusunda faylın yeni versiyası yüklənə bilməz.');
        }

        $attachments = $this->attachments($paths, $names ?? []);

        if ($attachments === []) {
            throw new InvalidArgumentException('Ən azı bir fayl yüklənməlidir.');
        }

        return DB::transaction(function () use ($file, $attachments, $user, $changeNote): ProcurementFileVersion {
            $number = 1 + (int) ProcurementFileVersion::query()
                ->where('procurement_file_id', $file->id)
                ->max('version_number');

            $version = ProcurementFileVersion::create([
                'procurement_file_id' => $file->id,
                'version_number' => $number,
                'attachments' => $attachments,
                'change_note' => filled($changeNote) ? trim($changeNote) : null,
                'uploaded_by_user_id' => $user->id,
            ]);

            $file->forceFill(['current_version_id' => $version->id])->save();

            return $version;
        });
    }

    /**
     * «Müştəriyə göndər»: cari versiya müştəriyə açılır, layihənin bütün portal
     * hesablarına bildiriş gedir, status → «Müştəriyə göndərildi».
     */
    public function send(ProcurementFile $file, User $user, ?string $note = null, ?Carbon $respondBy = null): Approval
    {
        if (! $file->status->canBeSent()) {
            throw new InvalidArgumentException('«'.$file->status->label().'» statusunda fayl müştəriyə göndərilə bilməz.');
        }

        $version = $file->currentVersion;

        if ($version === null || $version->files() === []) {
            throw new InvalidArgumentException('Göndərmək üçün faylın versiyası yoxdur.');
        }

        return DB::transaction(function () use ($file, $version, $user, $note, $respondBy): Approval {
            if ($version->sent_at === null) {
                $version->forceFill(['sent_at' => now()])->save();
            }

            $file->forceFill(['sent_version_id' => $version->id])->save();

            return $this->approvals->request($file, $user, $respondBy, [], $note);
        });
    }

    public function markOrdered(ProcurementFile $file): void
    {
        $file->transitionTo(ProcurementFileStatus::Ordered);
    }

    public function markDelivered(ProcurementFile $file): void
    {
        $file->transitionTo(ProcurementFileStatus::Delivered);
    }

    /** Ləğv: səbəb məcburidir; müştəriyə açıq cavabsız sorğu geri çəkilir. */
    public function cancel(ProcurementFile $file, string $reason): void
    {
        if (blank($reason)) {
            throw new InvalidArgumentException('Ləğv səbəbi məcburidir.');
        }

        DB::transaction(function () use ($file, $reason): void {
            $this->approvals->withdrawPending($file);
            $file->transitionTo(ProcurementFileStatus::Cancelled, trim($reason));
        });
    }

    /**
     * Faylın tarixçəsi (yeni → köhnə): versiyalar, göndərişlər, müştərinin
     * qərarları (şərhi ilə) və studiyanın status dəyişiklikləri.
     *
     * @return list<array{at: Carbon, actor: ?string, text: string, comment: ?string}>
     */
    public function history(ProcurementFile $file): array
    {
        $events = collect();

        foreach ($file->versions()->with('uploadedBy:id,name')->get() as $version) {
            $events->push([
                'at' => $version->created_at,
                'actor' => $version->uploadedBy?->name,
                'text' => 'v'.$version->version_number.' yükləndi: '.collect($version->files())->pluck('name')->implode(', '),
                'comment' => $version->change_note,
            ]);
        }

        foreach ($file->approvals()->with(['requestedBy:id,name', 'clientUser:id,name'])->orderBy('id')->get() as $approval) {
            $events->push([
                'at' => $approval->created_at,
                'actor' => $approval->requestedBy?->name,
                'text' => 'Müştəriyə göndərildi (göndəriş #'.$approval->version.')',
                'comment' => $approval->note,
            ]);

            if ($approval->decided_at !== null && in_array($approval->status, [ApprovalStatus::Approved, ApprovalStatus::Rejected], true)) {
                $events->push([
                    'at' => $approval->decided_at,
                    'actor' => $approval->clientUser?->name ?? 'Müştəri',
                    'text' => $approval->status === ApprovalStatus::Approved ? 'Müştəri razılaşdırdı' : 'Müştəri düzəliş tələb etdi',
                    'comment' => $approval->comment,
                ]);
            }
        }

        // Studiyanın öz keçidləri (sifariş, çatdırılma, ləğv) — activity log-dan.
        $staffStatuses = [
            ProcurementFileStatus::Ordered->value,
            ProcurementFileStatus::Delivered->value,
            ProcurementFileStatus::Cancelled->value,
        ];

        Activity::query()
            ->where('subject_type', $file->getMorphClass())
            ->where('subject_id', $file->id)
            ->whereIn('properties->attributes->status', $staffStatuses)
            ->with('causer')
            ->get()
            ->each(function (Activity $activity) use ($events): void {
                $status = ProcurementFileStatus::tryFrom((string) data_get($activity->properties, 'attributes.status'));

                if ($status === null) {
                    return;
                }

                $events->push([
                    'at' => $activity->created_at,
                    'actor' => $activity->causer instanceof User ? $activity->causer->name : null,
                    'text' => 'Status: '.$status->label(),
                    'comment' => data_get($activity->properties, 'attributes.cancel_reason'),
                ]);
            });

        return $events
            ->sortByDesc(fn (array $event) => $event['at']?->getTimestamp() ?? 0)
            ->values()
            ->all();
    }

    /** Versiyanın faylını verir. Avtorizasiya ÇAĞIRANDADIR. */
    public function download(ProcurementFileVersion $version, int $index): StreamedResponse
    {
        $file = $version->files()[$index] ?? null;

        abort_if($file === null, 404, 'Fayl tapılmadı.');
        abort_unless($this->readable($file['path']), 404, 'Fayl tapılmadı.');

        return Storage::disk(self::DISK)->download($file['path'], $this->filename($file['name'], $file['path']), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @param  array<int, string>|string  $paths
     * @param  array<string, string>  $names
     * @return list<array{path: string, name: string, size: int|null, mime: string|null}>
     */
    private function attachments(array|string $paths, array $names): array
    {
        $disk = Storage::disk(self::DISK);

        return collect(is_array($paths) ? $paths : [$paths])
            ->filter(fn ($path) => is_string($path) && $path !== '')
            ->values()
            ->map(function (string $path) use ($disk, $names): array {
                try {
                    $exists = $disk->exists($path);
                    $size = $exists ? $disk->size($path) : null;
                    $mime = $exists ? $disk->mimeType($path) : null;
                } catch (Throwable) {
                    $size = null;
                    $mime = null;
                }

                return [
                    'path' => $path,
                    'name' => (string) ($names[$path] ?? basename($path)),
                    'size' => $size,
                    'mime' => $mime ?: null,
                ];
            })
            ->all();
    }

    /** Disk kökündən kənara çıxan yol Flysystem-də istisna atır — 500 yox, 404. */
    private function readable(?string $path): bool
    {
        if (blank($path)) {
            return false;
        }

        try {
            return Storage::disk(self::DISK)->exists($path);
        } catch (Throwable) {
            return false;
        }
    }

    private function filename(string $name, string $path): string
    {
        $ext = pathinfo($name, PATHINFO_EXTENSION) ?: pathinfo($path, PATHINFO_EXTENSION);
        $base = Str::of(pathinfo($name, PATHINFO_FILENAME))->ascii()->replaceMatches('/[^A-Za-z0-9 _-]/', '')->trim();

        return ($base->isEmpty() ? 'komplektasiya' : $base).($ext ? '.'.strtolower($ext) : '');
    }
}
