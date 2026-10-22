<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «Satınalma» və «Vaxt uçotu» modulları silindi (2026-10-22, sahibkarın 10/11-ci
 * bəndləri). Onlara aid avtomatlaşdırmalar artıq heç nə etmir:
 *  - rule-23 «Satınalma sifarişi yerləşdirilib» və rule-24 «Çatdırılma gecikib»
 *    satınalma sifarişlərini oxuyurdu;
 *  - rule-31 «Vaxt istifadəsi həddi keçib» vaxt uçotuna bağlı idi.
 * «Avtomatlaşdırmalar» siyahısında heç nə etməyən açar qalmasın deyə katalog
 * sətirləri (platforma + studiya nüsxələri) silinir. Seeder də onları artıq
 * yaratmır. Cədvəllərə (purchase_orders, suppliers, time_entries) toxunulmur.
 */
return new class extends Migration
{
    private const CODES = ['rule-23', 'rule-24', 'rule-31'];

    public function up(): void
    {
        DB::table('automation_rules')->whereIn('code', self::CODES)->delete();
    }

    public function down(): void
    {
        // Seeder bu kodları artıq yaratmır; geri qaytarmaq üçün modulun özü lazımdır.
    }
};
