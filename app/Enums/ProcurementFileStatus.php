<?php

namespace App\Enums;

/**
 * Komplektasiya faylının (Excel/PDF) həyat dövrü — sahibkarın 2026-10-22
 * tələbi (bənd 9, fayl əsaslı komplektasiya).
 *
 *   Qaralama → Müştəriyə göndərildi → Razılaşdırıldı → Sifariş edildi → Çatdırıldı
 *                         ↘ Düzəliş tələb olunur → (yeni versiya) → Müştəriyə göndərildi
 *   Çatdırılmamış istənilən vəziyyət → Ləğv edildi
 *
 * Kim nəyi edir:
 *  - «Müştəriyə göndərildi» — studiya (`ProcurementFileService::send()`); təkrar
 *    göndəriş (yeni versiya) `sent → sent` keçididir.
 *  - «Razılaşdırıldı» / «Düzəliş tələb olunur» — YALNIZ müştəri, portalda
 *    (`ApprovalService::decide()` → `ProcurementFile::applyApprovalStatus()`).
 *  - «Sifariş edildi», «Çatdırıldı», «Ləğv edildi» — yalnız studiya.
 *
 * Keçidlər modeldə də yoxlanılır (`ProcurementFile::booted`), yəni panel
 * düyməsindən yan keçən birbaşa `update()` da qadağan keçidi yaza bilmir.
 */
enum ProcurementFileStatus: string
{
    use Concerns\TranslatesLabels;

    case Draft = 'draft';
    case Sent = 'sent';
    case Approved = 'approved';
    case ChangesRequested = 'changes_requested';
    case Ordered = 'ordered';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Qaralama',
            self::Sent => 'Müştəriyə göndərildi',
            self::Approved => 'Razılaşdırıldı',
            self::ChangesRequested => 'Düzəliş tələb olunur',
            self::Ordered => 'Sifariş edildi',
            self::Delivered => 'Çatdırıldı',
            self::Cancelled => 'Ləğv edildi',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Sent => 'warning',
            self::Approved => 'success',
            self::ChangesRequested => 'danger',
            self::Ordered => 'info',
            self::Delivered => 'success',
            self::Cancelled => 'gray',
        };
    }

    /**
     * İcazəli keçidlər (mənbə → hədəflər).
     *
     * @return array<string, list<self>>
     */
    public static function transitions(): array
    {
        return [
            self::Draft->value => [self::Sent, self::Cancelled],
            self::Sent->value => [self::Sent, self::Approved, self::ChangesRequested, self::Cancelled],
            self::ChangesRequested->value => [self::Sent, self::Cancelled],
            self::Approved->value => [self::Ordered, self::Cancelled],
            self::Ordered->value => [self::Delivered, self::Cancelled],
            self::Delivered->value => [],
            self::Cancelled->value => [],
        ];
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, self::transitions()[$this->value] ?? [], true);
    }

    /** Studiya yeni versiya yükləyə bilər: fayl hələ razılaşdırılmayıb. */
    public function acceptsNewVersion(): bool
    {
        return in_array($this, [self::Draft, self::Sent, self::ChangesRequested], true);
    }

    /** «Müştəriyə göndər» düyməsi (ilk göndəriş və ya yeni versiyanın göndərişi). */
    public function canBeSent(): bool
    {
        return $this->canTransitionTo(self::Sent);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
