<?php

namespace App\Models;

use App\Enums\ExpenseCategory;
use App\Enums\ExpenseStatus;
use App\Models\Concerns\HasOptimisticLock;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Ofis xərci (2026-10-22, sahibkarın 13-cü bəndi): xərc LAYİHƏYƏ BAĞLI DEYİL —
 * icarə, kommunal, proqram təminatı və s. Mühasibatlıq domenidir (Domain::Payments),
 * «yalnız öz layihələri» qaydası ona tətbiq olunmur.
 *
 * `expenses.project_id` sütunu QƏSDƏN SAXLANILIB (nullable, silinmir və NULL-a
 * yazılmır — məlumat itkisi olmasın), amma kod onu artıq oxumur və yazmır:
 * fillable-da yoxdur, formada/cədvəldə/policy-də istifadə olunmur.
 */
class Expense extends Model
{
    use HasFactory, HasOptimisticLock, LogsActivity, SoftDeletes;

    protected $fillable = [
        'category', 'vendor', 'amount', 'currency',
        'date', 'description', 'status', 'created_by_user_id', 'approved_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'category' => ExpenseCategory::class,
            'status' => ExpenseStatus::class,
            'amount' => 'decimal:2',
            'date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $expense): void {
            // Enforced at the model, not only in the Filament form: any other
            // write path (import, console, API) could store a negative expense,
            // which flips the sign of the studio's cost.
            if ((float) $expense->amount <= 0) {
                throw new \RuntimeException('Xərcin məbləği sıfırdan böyük olmalıdır.');
            }

            // Four-eyes: the person who filed a claim cannot also approve it.
            $approved = in_array($expense->status, [ExpenseStatus::Approved, ExpenseStatus::Paid], true);

            if ($approved && $expense->approved_by_user_id
                && $expense->approved_by_user_id === $expense->created_by_user_id) {
                throw new \RuntimeException('Xərci yazan şəxs onu özü təsdiqləyə bilməz.');
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['category', 'vendor', 'amount', 'date', 'status', 'approved_by_user_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }
}
