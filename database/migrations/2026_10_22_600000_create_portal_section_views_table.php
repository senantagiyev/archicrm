<?php

use App\Services\Portal\PortalBadges;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Portal «yeni» nişanları (sahibkar, 2026-10-22: «hər modulun altına rəqəm
 * qoy ki, müştəri bilsin ki yeni nəsə gəlib»).
 *
 * Müştəri hesabı bölməni (layihənin «Fayllar»ı, «Komplektasiya»sı … və ya
 * qlobal «Sənədlər») son dəfə NƏ VAXT açıb — nişan bu andan sonra müştəriyə
 * açılan elementləri sayır ({@see PortalBadges}).
 *
 * `project_id` qlobal bölmədə (Sənədlər) NULL-dur. NULL unikal indeksdə
 * toqquşmur (CLAUDE.md tələsi), ona görə həmin sətir kodda «yenilə, yoxdursa
 * yarat» ilə yazılır, oxunanda isə `max(last_seen_at)` götürülür — paralel
 * sorğu ikinci sətir yaratsa da nəticə dəyişmir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_section_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_user_id')->constrained('client_users')->cascadeOnDelete();
            $table->string('section', 32);
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamp('last_seen_at');
            $table->timestamps();

            $table->unique(['client_user_id', 'section', 'project_id']);
        });

        // Nişanlar deploy anından sayılır: mövcud müştəri əvvəllər paylaşılan
        // hər şeyi «yeni» görməsin. Təkrar işə salınsa köhnə dəyər qalır.
        if (Schema::hasTable('settings') && ! DB::table('settings')->where('key', PortalBadges::SINCE_SETTING)->exists()) {
            DB::table('settings')->insert([
                'key' => PortalBadges::SINCE_SETTING,
                'value' => now()->format('Y-m-d H:i:s'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            Cache::forget('settings_all');
        }
    }

    public function down(): void
    {
        DB::table('settings')->where('key', PortalBadges::SINCE_SETTING)->delete();
        Cache::forget('settings_all');
        Schema::dropIfExists('portal_section_views');
    }
};
