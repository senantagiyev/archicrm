<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Translatable\HasTranslations;

/**
 * A named brief question-set (TZ §8.8) — e.g. residential vs commercial. The
 * studio picks one per project; the wizard shows only that template's sections.
 *
 * İki mənşə var:
 *  • SİSTEM şablonu — açarı `BANK_KEYS`-dədir (Quick / Yaşayış / Kommersiya),
 *    git-dəki bankdan seed olunur. Paneldən BİRBAŞA redaktə olunur (nüsxə
 *    yoxdur); ilk redaktədə `customized_at` vurulur və seeder həmin şablonun
 *    məzmununa bir daha toxunmur — admin dəyişikliyi qorunur.
 *  • FƏRDİ brif — konstruktorda hazırlanmış şablon («Sənan bəy üçün
 *    hazırlanmış brif»).
 */
class BriefTemplate extends Model
{
    use HasTranslations;

    protected $fillable = [
        'created_by_user_id', 'key', 'level', 'name', 'description',
        'is_default', 'active', 'position',
    ];

    public array $translatable = ['name', 'description'];

    /** Seeder-in (git bankının) idarə etdiyi şablonların açarları. */
    public const BANK_KEYS = ['quick', 'residential', 'commercial'];

    /** Spec Part 8.1 — the two brief levels. */
    public const LEVEL_QUICK = 'quick';

    public const LEVEL_PREMIUM = 'premium';

    /** Studiyanın konstruktorda hazırladığı brif. */
    public const LEVEL_CUSTOM = 'custom';

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'active' => 'boolean', 'customized_at' => 'datetime'];
    }

    public function sections(): HasMany
    {
        return $this->hasMany(BriefSection::class)->orderBy('position');
    }

    /**
     * Fərdi brifin YEGANƏ bölməsi. Konstruktor sualları ayrıca bölmələrə
     * bölmür — müştəri üçün fərdi brif bir vərəqdir; bölmə isə portalın
     * bölmə-əsaslı mühərriki (URL, proqres, göndərmə) üçün texniki qabdır.
     */
    public function primarySection(): HasOne
    {
        return $this->hasOne(BriefSection::class)->orderBy('position');
    }

    /**
     * Şablonun bütün sualları bölmələr üzərindən. Oxumaq üçündür — yaratma
     * bölməyə bağlı olduğu üçün `QuestionsRelationManager` onu özü edir.
     */
    public function questions(): HasManyThrough
    {
        // Yalnız AKTİV suallar: silinmiş (cavabı olduğu üçün deaktiv edilmiş)
        // və bankdan çıxarılmış suallar nə sayda, nə konstruktorda görünməlidir.
        return $this->hasManyThrough(BriefQuestion::class, BriefSection::class)
            ->where('brief_questions.active', true)
            ->orderBy('brief_questions.position')
            ->orderBy('brief_questions.id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function isSystem(): bool
    {
        return in_array($this->key, self::BANK_KEYS, true);
    }

    public function isCustom(): bool
    {
        return ! $this->isSystem();
    }

    /** Admin paneldə dəyişdirilib — seeder artıq bu şablonun məzmununu yazmır. */
    public function isCustomized(): bool
    {
        return $this->customized_at !== null;
    }

    /** Paneldən gələn hər məzmun dəyişikliyində çağırılır (`BriefBuilderService`). */
    public function markCustomized(): void
    {
        if ($this->customized_at === null) {
            $this->forceFill(['customized_at' => now()])->saveQuietly();
        }
    }

    public function isQuick(): bool
    {
        return $this->level === self::LEVEL_QUICK;
    }

    /** Human label for the level, used wherever the studio picks a template. */
    public function levelLabel(): string
    {
        return match ($this->level) {
            self::LEVEL_QUICK => 'Quick Brief (~3 dəq)',
            self::LEVEL_CUSTOM => 'Fərdi briflər',
            default => 'Premium Brief',
        };
    }

    /**
     * The template a new brief defaults to. Never a Quick Brief: the short
     * questionnaire is something the studio switches to deliberately, so an
     * unattended project always opens on the full one. Fərdi brif də deyil —
     * o, yalnız açıq seçimlə göndərilir.
     */
    public static function default(): ?self
    {
        return static::query()->where('is_default', true)->where('level', self::LEVEL_PREMIUM)->orderBy('id')->first()
            ?? static::query()->where('active', true)->where('level', self::LEVEL_PREMIUM)->orderBy('position')->orderBy('id')->first();
    }
}
