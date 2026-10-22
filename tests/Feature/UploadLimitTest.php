<?php

namespace Tests\Feature;

use App\Rules\SafeUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Finder\Finder;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * Sahibkarın tələbi (2026-10-22, bənd 3): fayl yükləmə limiti HƏR YERDƏ 100 MB.
 *
 * Limit üç qatdadır və üçü də eyni olmalıdır — biri kiçik qalsa, fayl həmin
 * qatda səssizcə rədd olunur: Livewire müvəqqəti yükləmə qaydası (bütün
 * Filament FileUpload-larının qapısı), sahənin öz `maxSize()`-i və portal
 * controller-lərinin `max:` qaydası. Server (nginx/PHP) dördüncü qatdır və
 * deploy zamanı ayrıca artırılır.
 */
class UploadLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_shared_limit_is_100_megabytes(): void
    {
        $this->assertSame(102400, SafeUpload::MAX_KILOBYTES);
        $this->assertSame('max:102400', SafeUpload::maxRule());
    }

    /** Livewire-in standart 12 MB qaydası hər Filament yükləməsini 12 MB-da kəsirdi. */
    public function test_livewire_temporary_upload_gate_allows_100_megabytes(): void
    {
        $rules = config('livewire.temporary_file_upload.rules');

        $this->assertIsArray($rules);
        $this->assertContains('max:'.SafeUpload::MAX_KILOBYTES, $rules);
        $this->assertNotContains('svg', config('livewire.temporary_file_upload.preview_mimes'));
    }

    /** Hər FileUpload ümumi sabiti işlədir — əllə yazılmış kiçik rəqəm qalmır. */
    public function test_every_panel_file_upload_uses_the_shared_limit(): void
    {
        $offenders = [];
        $count = 0;

        foreach ((new Finder)->files()->in(app_path())->name('*.php') as $file) {
            preg_match_all('/->maxSize\(([^)]*)\)/', $file->getContents(), $matches);

            foreach ($matches[1] as $argument) {
                $count++;

                if (! in_array(trim($argument), ['SafeUpload::MAX_KILOBYTES', '\\App\\Rules\\SafeUpload::MAX_KILOBYTES', '102400'], true)) {
                    $offenders[] = $file->getRelativePathname().': maxSize('.$argument.')';
                }
            }
        }

        $this->assertGreaterThan(0, $count);
        $this->assertSame([], $offenders);
    }

    /** Portal controller-lərində fayl qaydalarında köhnə kiçik `max:` qalmayıb. */
    public function test_portal_upload_rules_use_the_shared_limit(): void
    {
        foreach ((new Finder)->files()->in(app_path('Http'))->name('*.php') as $file) {
            $contents = $file->getContents();

            if (! str_contains($contents, "'file'")) {
                continue;
            }

            $this->assertDoesNotMatchRegularExpression(
                "/'file',\s*'max:\d+'/",
                $contents,
                $file->getRelativePathname().' fayl qaydasında sabit max: işlədir',
            );
        }
    }

    public function test_portal_chat_accepts_a_50_mb_file_and_rejects_above_100_mb(): void
    {
        Storage::fake('public');
        $studio = StudioWorld::make('upload100');

        $this->actingAs($studio->portalUser, 'customer')
            ->post(route('portal.chat.send', $studio->project), [
                'attachment' => UploadedFile::fake()->create('plan.pdf', 51200, 'application/pdf'),
            ])
            ->assertOk();

        $this->actingAs($studio->portalUser, 'customer')
            ->postJson(route('portal.chat.send', $studio->project), [
                'attachment' => UploadedFile::fake()->create('boyuk.pdf', SafeUpload::MAX_KILOBYTES + 1, 'application/pdf'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attachment');
    }
}
