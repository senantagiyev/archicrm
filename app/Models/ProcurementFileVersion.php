<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Komplektasiya faylının versiyası. Yeni versiya köhnəni əvəz etmir — hamısı
 * qalır. Müştəri yalnız `sent_at` dolu (ona göndərilmiş) versiyaları görür.
 * Fayllar `local` (qapalı) diskdədir və yalnız avtorizasiyalı marşrutla verilir.
 */
class ProcurementFileVersion extends Model
{
    protected $fillable = [
        'procurement_file_id', 'version_number', 'attachments', 'change_note',
        'uploaded_by_user_id', 'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'attachments' => 'array',
            'sent_at' => 'datetime',
        ];
    }

    public function procurementFile(): BelongsTo
    {
        return $this->belongsTo(ProcurementFile::class);
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    public function isSent(): bool
    {
        return $this->sent_at !== null;
    }

    /**
     * Versiyanın faylları sıra ilə.
     *
     * @return list<array{path: string, name: string, size: int|null, mime: string|null}>
     */
    public function files(): array
    {
        return collect($this->attachments ?? [])
            ->filter(fn ($file) => is_array($file) && filled($file['path'] ?? null))
            ->map(fn (array $file) => [
                'path' => (string) $file['path'],
                'name' => filled($file['name'] ?? null) ? (string) $file['name'] : basename((string) $file['path']),
                'size' => isset($file['size']) ? (int) $file['size'] : null,
                'mime' => $file['mime'] ?? null,
            ])
            ->values()
            ->all();
    }
}
