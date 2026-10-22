<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\LegacyStudioState;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * `studios:consolidate --keep=ID [--dry-run] [--force]` — köçürmə iki
 * məlumatlı studiya görüb dayananda operatorun aləti.
 */
class ConsolidateStudiosCommandTest extends TestCase
{
    use LegacyStudioState;

    private StudioWorld $keep;

    private StudioWorld $drop;

    private int $keepId;

    private int $dropId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateFreshInMemoryDatabase();

        $this->keep = StudioWorld::make('alfa');
        $this->keepId = $this->restoreStudios();

        $this->drop = StudioWorld::make('beta');
        $this->dropId = $this->addStudio('beta');
        $this->claimUntaggedRows($this->dropId);
    }

    public function test_dry_run_reports_counts_and_files_but_deletes_nothing(): void
    {
        $this->artisan('studios:consolidate', ['--keep' => $this->keepId, '--dry-run' => true])
            ->expectsOutputToContain('SAXLANILIR')
            ->expectsOutputToContain('Silinəcək sətirlər')
            ->expectsOutputToContain('documents.file_path: docs/beta-contract.pdf')
            ->expectsOutputToContain('heç nə silinmədi')
            ->assertSuccessful();

        $this->assertSame(2, DB::table('tenants')->count());
        $this->assertSame(4, DB::table('projects')->count());
    }

    public function test_without_confirmation_nothing_is_deleted(): void
    {
        $this->artisan('studios:consolidate', ['--keep' => $this->keepId])
            ->expectsConfirmation('Yuxarıdakı məlumat BİRDƏFƏLİK silinsin?', 'no')
            ->expectsOutputToContain('Ləğv edildi')
            ->assertSuccessful();

        $this->assertSame(4, DB::table('projects')->count());
    }

    public function test_force_deletes_the_other_studio_and_the_migration_then_runs(): void
    {
        $this->artisan('studios:consolidate', ['--keep' => $this->keepId, '--force' => true])
            ->expectsOutputToContain('php artisan migrate')
            ->assertSuccessful();

        $this->assertSame([$this->keepId], DB::table('tenants')->pluck('id')->all());
        $this->assertDatabaseHas('projects', ['id' => $this->keep->project->id]);
        $this->assertDatabaseMissing('projects', ['id' => $this->drop->project->id]);
        $this->assertDatabaseMissing('users', ['id' => $this->drop->user('owner')->id]);
        $this->assertDatabaseMissing('client_users', ['id' => $this->drop->portalUser->id]);
        $this->assertDatabaseHas('users', ['id' => $this->keep->user('owner')->id]);
        $this->assertDatabaseHas('client_users', ['id' => $this->keep->portalUser->id]);

        // Qalan tək studiya ilə köçürmə dayanmadan işləyir.
        $this->removalMigration()->up();

        $this->assertFalse(Schema::hasTable('tenants'));
        $this->assertDatabaseHas('projects', ['id' => $this->keep->project->id]);
    }

    public function test_an_unknown_keep_id_is_refused(): void
    {
        $this->artisan('studios:consolidate', ['--keep' => 999])
            ->expectsOutputToContain('--keep=<id>')
            ->assertExitCode(2);

        $this->assertSame(2, DB::table('tenants')->count());
    }
}
