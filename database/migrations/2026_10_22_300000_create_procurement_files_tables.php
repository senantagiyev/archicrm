<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fayl əsaslı komplektasiya (sahibkar, 2026-10-22, bənd 9).
 *
 * Köhnə `procurement_items` cədvəlinə TOXUNULMUR — məlumat qalır, yalnız UI-dan
 * gizlənib. Yeni model: layihədə komplektasiya FAYLLARI (Excel/PDF), hər faylın
 * versiyaları (köhnələr silinmir) və müştəriyə göndəriş/qərar dövrü
 * (`approvals`, polimorf — `procurement_file`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procurement_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('note')->nullable();
            $table->string('status', 32)->default('draft');
            // Studiyanın ən son yüklədiyi versiya və müştəriyə ən son GÖNDƏRİLMİŞ
            // versiya ayrıdır: göndərişdən sonra yüklənən versiya müştəriyə
            // yalnız yenidən göndəriləndə açılır.
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->unsignedBigInteger('sent_version_id')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('ordered_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('tenant_id');
            $table->index(['project_id', 'status']);
        });

        Schema::create('procurement_file_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('procurement_file_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            // [{path, name, size, mime}] — Excel və PDF bir versiyada birlikdə ola bilər.
            $table->json('attachments');
            $table->text('change_note')->nullable();
            $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            // Müştəriyə ilk dəfə göndərildiyi an; null = müştəri bu versiyanı görmür.
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
            // Ad əl ilə: avtomatik ad (68 simvol) MySQL-in 64 simvol həddini keçir.
            $table->unique(['procurement_file_id', 'version_number'], 'proc_file_versions_file_version_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('procurement_file_versions');
        Schema::dropIfExists('procurement_files');
    }
};
