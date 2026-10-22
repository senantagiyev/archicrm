<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ödəniş statusunu tarixlərlə uzlaşdırır — `Payment::syncStatusWithDates()`
 * qaydasının mövcud sətirlərə tətbiqi (məlumat silinmir):
 *
 *  1. «Ödənilib», amma `paid_at` boş → `paid_at = updated_at` (yoxdursa
 *     `created_at`). Belə pul heç bir ayın «Daxil olan» rəqəminə düşmürdü;
 *     ən yaxın məlum an — statusun son dəyişdiyi an — götürülür.
 *  2. «Gecikib», amma son tarixi keçməyib (və ya tarixi yoxdur) → «Gözlənilir».
 *     Əvvəl tarix gələcəyə dəyişdiriləndə status geri qayıtmırdı.
 *
 * «Gözlənilir» → «Gecikib» keçidi QƏSDƏN burada edilmir: onu gecə əmri
 * (payments:mark-overdue) bildirişlə birlikdə edir; ekran isə gecikməni
 * onsuz da tarixdən göstərir (Payment::effectiveStatus()).
 */
return new class extends Migration
{
    public function up(): void
    {
        $today = now()->toDateString();

        DB::table('payments')
            ->where('status', 'paid')
            ->whereNull('paid_at')
            ->update(['paid_at' => DB::raw('COALESCE(updated_at, created_at)')]);

        DB::table('payments')
            ->where('status', 'overdue')
            ->where(fn ($query) => $query->whereNull('due_date')->orWhereDate('due_date', '>=', $today))
            ->update(['status' => 'pending']);

    }

    public function down(): void
    {
        // Məlumat düzəlişidir — geri qaytarmaq köhnə uyğunsuzluğu bərpa etmək olardı.
    }
};
