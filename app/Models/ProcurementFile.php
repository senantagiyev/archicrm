<?php

namespace App\Models;

use App\Enums\ApprovalStatus;
use App\Enums\ProcurementFileStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use InvalidArgumentException;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Komplektasiya faylı (Excel/PDF) — layihə kartının «Komplektasiya» tabı və
 * portalın «Komplektasiya» bölməsi (sahibkar, 2026-10-22, bənd 9).
 *
 * Köhnə pozisiya cədvəli (`procurement_items`) silinməyib, sadəcə UI-dan
 * gizlənib; bu model onu əvəz edir.
 *
 * Status keçidləri {@see ProcurementFileStatus::transitions()} ilə məhdudlaşır
 * və BURADA, `updating` hook-unda yoxlanılır — panel düyməsi gizlənsə belə
 * birbaşa `update(['status' => …])` qadağan keçidi yaza bilməz.
 *
 * Müştəriyə görünmə: fayl ən azı bir dəfə göndərilibsə (`sent_version_id`
 * dolu). Göndərilməmiş qaralama və göndərilməmiş yeni versiya portalda yoxdur.
 */
class ProcurementFile extends Model
{
    use LogsActivity;

    protected $fillable = [
        'project_id', 'title', 'note', 'created_by_user_id',
    ];

    protected $attributes = [
        'status' => 'draft',
    ];

    protected function casts(): array
    {
        return [
            'status' => ProcurementFileStatus::class,
            'sent_at' => 'datetime',
            'ordered_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $file): void {
            if (! $file->isDirty('status')) {
                return;
            }

            // getRawOriginal: getOriginal() enum cast tətbiq edir (CLAUDE.md tələsi).
            $from = ProcurementFileStatus::tryFrom((string) $file->getRawOriginal('status')) ?? ProcurementFileStatus::Draft;

            if (! $from->canTransitionTo($file->status)) {
                throw new InvalidArgumentException(
                    'Komplektasiya faylının statusu «'.$from->label().'» → «'.$file->status->label().'» dəyişdirilə bilməz.'
                );
            }
        });

        // Müştəriyə göndərilmiş fayl silinmir — onun cavabı və tarixçəsi var.
        // Lazım deyilsə «Ləğv et» (səbəblə) istifadə olunur.
        static::deleting(function (self $file): void {
            if ($file->wasEverSent()) {
                throw new InvalidArgumentException('Müştəriyə göndərilmiş komplektasiya faylı silinə bilməz — ləğv edin.');
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['title', 'status', 'current_version_id', 'sent_version_id', 'cancel_reason'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ProcurementFileVersion::class)->orderByDesc('version_number');
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(ProcurementFileVersion::class, 'current_version_id');
    }

    /** Müştəriyə ən son göndərilmiş versiya — portal yalnız bunu «cari» kimi göstərir. */
    public function sentVersion(): BelongsTo
    {
        return $this->belongsTo(ProcurementFileVersion::class, 'sent_version_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function approvals(): MorphMany
    {
        return $this->morphMany(Approval::class, 'approvable');
    }

    /** @param Builder<self> $query */
    public function scopeVisibleToClient(Builder $query): Builder
    {
        return $query->whereNotNull('sent_version_id');
    }

    public function wasEverSent(): bool
    {
        return $this->getRawOriginal('sent_version_id') !== null || $this->sent_version_id !== null;
    }

    /** Müştərinin ən son qərarı (təsdiq / düzəliş tələbi) — panelin «Müştərinin cavabı». */
    public function latestDecision(): ?Approval
    {
        $approvals = $this->relationLoaded('approvals')
            ? $this->approvals
            : $this->approvals()->get();

        return $approvals
            ->filter(fn (Approval $a) => in_array($a->status, [ApprovalStatus::Approved, ApprovalStatus::Rejected], true))
            ->sortByDesc(fn (Approval $a) => $a->decided_at?->getTimestamp() ?? 0)
            ->first();
    }

    /** Cavab gözləyən göndəriş (portalda qərar düymələri yalnız bu olduqda). */
    public function pendingApproval(): ?Approval
    {
        $approvals = $this->relationLoaded('approvals')
            ? $this->approvals
            : $this->approvals()->get();

        return $approvals
            ->filter(fn (Approval $a) => $a->status === ApprovalStatus::Pending)
            ->sortByDesc('id')
            ->first();
    }

    /** Versiyanı göndərmədən yüklənmiş daha yeni versiya varmı (panel xəbərdarlığı). */
    public function hasUnsentNewerVersion(): bool
    {
        return $this->current_version_id !== null
            && (int) $this->current_version_id !== (int) $this->sent_version_id;
    }

    /**
     * Statusu dəyişir və uyğun vaxt damğasını qoyur. Keçid icazəsi `updating`
     * hook-unda yoxlanılır.
     */
    public function transitionTo(ProcurementFileStatus $to, ?string $cancelReason = null): void
    {
        $this->status = $to;

        match ($to) {
            ProcurementFileStatus::Sent => $this->sent_at = now(),
            ProcurementFileStatus::Ordered => $this->ordered_at = now(),
            ProcurementFileStatus::Delivered => $this->delivered_at = now(),
            ProcurementFileStatus::Cancelled => $this->forceFill(['cancelled_at' => now(), 'cancel_reason' => $cancelReason]),
            default => null,
        };

        $this->save();
    }

    /**
     * Razılaşdırma servisinin çağırışı (`ApprovalService::setSubjectStatus`):
     * göndəriş → «Müştəriyə göndərildi», müştərinin təsdiqi → «Razılaşdırıldı»,
     * rəddi → «Düzəliş tələb olunur».
     */
    public function applyApprovalStatus(ApprovalStatus $status): void
    {
        $target = match ($status) {
            ApprovalStatus::Pending => ProcurementFileStatus::Sent,
            ApprovalStatus::Approved => ProcurementFileStatus::Approved,
            ApprovalStatus::Rejected => ProcurementFileStatus::ChangesRequested,
            default => null,
        };

        if ($target !== null) {
            $this->transitionTo($target);
        }
    }
}
