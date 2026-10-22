<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Əvvəl hər studiyaya «Premium brif (şəkilli)» — sistem Premium şablonunun
 * studiya nüsxəsi (copy-on-write) — yaradırdı.
 *
 * Studiyalar (multi-tenancy) 2026-10-22-də tam silindi: sistem şablonu indi
 * birbaşa redaktə olunur, nüsxə anlayışı yoxdur. Bu köçürmə artıq işləmiş
 * bazalarda yaratdığı nüsxələri `2026_10_22_500000_remove_multi_tenancy`
 * birləşdirir (nüsxə qalib gəlir, orijinal gizlənir). Təzə quraşdırmada isə
 * nüsxə yaratmağa ehtiyac yoxdur — ona görə köçürmə qəsdən boşdur
 * (köhnə `BriefBuilderService::provisionStudioPremium()` də silinib).
 */
return new class extends Migration
{
    public function up(): void
    {
        //
    }

    public function down(): void
    {
        //
    }
};
