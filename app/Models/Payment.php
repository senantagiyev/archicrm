<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Models\Concerns\HasOptimisticLock;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Payment extends Model
{
    use HasFactory, HasOptimisticLock, LogsActivity;

    protected $fillable = [
        'project_id', 'procurement_item_id', 'title', 'amount', 'due_date', 'paid_at', 'method', 'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'amount' => 'decimal:2',
            'due_date' => 'date',
            'paid_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $payment): void {
            $payment->syncStatusWithDates();

            // `Expense.php:41` ilə eyni qoruma: `minValue(0.01)` yalnız
            // `PaymentsRelationManager.php:38` formasındadır, yəni idxal, konsol
            // və API yolu açıq idi. Mənfi ödəniş maliyyə icmalında
            // gəliri (`SUM(amount)`) azaldır — 1 000 + (−400) = 600 — və layihənin
            // borc rəqəmini pozur. Sıfır da qəbul edilmir: məbləğsiz ödəniş
            // sətri heç bir maliyyə hadisəsini ifadə etmir.
            if ((float) $payment->amount <= 0) {
                throw new \RuntimeException('Ödənişin məbləği sıfırdan böyük olmalıdır.');
            }

            // Komplektasiya pozisiyasına bağlanan ödəniş həmin pozisiyanın
            // «faktiki ödənişi» kimi göstərilir. Başqa layihənin (və ya başqa
            // studiyanın) pozisiyasına bağlamaq yad layihənin göstəricisini
            // dəyişərdi — forma seçimi məhdudlaşdırır, bura son səddir.
            if ($payment->procurement_item_id !== null && $payment->isDirty(['procurement_item_id', 'project_id'])) {
                $itemProject = ProcurementItem::query()
                    ->withoutGlobalScopes()
                    ->whereKey($payment->procurement_item_id)
                    ->value('project_id');

                if ($itemProject === null || (int) $itemProject !== (int) $payment->project_id) {
                    throw new \RuntimeException('Ödəniş yalnız öz layihəsinin komplektasiya pozisiyasına bağlana bilər.');
                }
            }
        });
    }

    /**
     * Status və `paid_at` HƏR saxlanmada tarixlərlə uzlaşdırılır (mühasib üçün
     * «status düzgündürmü?» sualı yaranmasın):
     *
     *  - «Ödənilib» → `paid_at` boşdursa indiki an yazılır. Əvvəl «Ödənilib»
     *    statusu `paid_at`-sız saxlanıla bilirdi (forma sahəsi gizli/boş, idxal,
     *    konsol) və belə pul heç bir ayın «Daxil olan» rəqəminə düşmürdü.
     *  - Ödənilməmiş → `paid_at` silinir (Ödənilib → Gözlənilir geri qaytarılanda
     *    köhnə fakt tarixi qalırdı) və status son ödəniş tarixindən çıxarılır:
     *    tarix keçibsə «Gecikib», əks halda «Gözlənilir». Əvvəl «Gecikib» yalnız
     *    gecə əmri ilə qoyulurdu və tarix gələcəyə dəyişdiriləndə geri QAYITMIRDI —
     *    ödəniş həmişəlik «Gecikib» qalırdı.
     */
    public function syncStatusWithDates(): void
    {
        if ($this->status === PaymentStatus::Paid) {
            $this->paid_at ??= now();

            return;
        }

        $this->paid_at = null;
        $this->status = $this->dueDatePassed() ? PaymentStatus::Overdue : PaymentStatus::Pending;
    }

    /**
     * Ekranda göstəriləcək status: saxlanmış status gecə əmri işləyənə qədər
     * köhnə ola bilər (dünən «Gözlənilir» idi, bu gün tarixi keçib), ona görə
     * gecikmə tarixdən hesablanır.
     */
    public function effectiveStatus(): PaymentStatus
    {
        if ($this->status === PaymentStatus::Paid) {
            return PaymentStatus::Paid;
        }

        return $this->dueDatePassed() ? PaymentStatus::Overdue : PaymentStatus::Pending;
    }

    /** Neçə gün gecikir; gecikmirsə `null`. */
    public function daysOverdue(): ?int
    {
        if ($this->effectiveStatus() !== PaymentStatus::Overdue) {
            return null;
        }

        return (int) $this->due_date->copy()->startOfDay()->diffInDays(today(), true);
    }

    private function dueDatePassed(): bool
    {
        return $this->due_date !== null && $this->due_date->copy()->startOfDay()->lt(today());
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['title', 'amount', 'due_date', 'status', 'paid_at', 'method', 'procurement_item_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function procurementItem(): BelongsTo
    {
        return $this->belongsTo(ProcurementItem::class);
    }
}
