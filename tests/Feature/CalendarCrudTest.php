<?php

namespace Tests\Feature;

use App\Filament\Pages\Calendar;
use App\Models\Meeting;
use App\Models\User;
use App\Support\AccessMatrix;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Features\SupportRedirects\SupportRedirects;
use Livewire\Livewire;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * Təqvimdə görüş CRUD-u: yaratma (düymə və ya boş günə klik), redaktə,
 * silmə — təqvimdən çıxmadan. Əvvəl təqvim yalnız oxumaq üçün idi.
 */
class CalendarCrudTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $studio;

    protected function setUp(): void
    {
        parent::setUp();

        $this->studio = StudioWorld::make('calcrud');
    }

    protected function tearDown(): void
    {
        AccessMatrix::flushCache();

        parent::tearDown();
    }

    public function test_a_meeting_is_created_updated_and_deleted_from_the_calendar(): void
    {
        $this->asStaff('owner');
        $project = $this->studio->project;

        // Boş günə klik: tarix əvvəlcədən doldurulur.
        Livewire::test(Calendar::class)
            ->assertActionVisible('createMeeting')
            ->mountAction('createMeeting', ['date' => '2026-10-15'])
            ->assertActionDataSet(['starts_at' => '2026-10-15 10:00'])
            ->setActionData(['project_id' => $project->id, 'title' => 'Obyektə baxış', 'starts_at' => '2026-10-15 10:00:00', 'ends_at' => '2026-10-15 11:00:00'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertDispatched('calendar-refresh');

        $meeting = Meeting::where('title', 'Obyektə baxış')->firstOrFail();
        $this->assertSame($project->id, $meeting->project_id);

        // Təqvim lenti görüşü id ilə qaytarır — JS redaktə modalını onunla açır.
        $events = $this->getJson(route('calendar.events', ['start' => '2026-10-01', 'end' => '2026-10-31']))->assertOk()->json();
        $event = collect($events)->firstWhere('extendedProps.meetingId', $meeting->id);
        $this->assertNotNull($event, 'Görüş təqvimdə görünməlidir.');

        // Redaktə.
        Livewire::test(Calendar::class)
            ->mountAction('editMeeting', ['meeting' => $meeting->id])
            ->assertActionDataSet(['title' => 'Obyektə baxış'])
            ->setActionData(['title' => 'Obyektə baxış (köçürüldü)', 'starts_at' => '2026-10-16 12:00:00', 'ends_at' => '2026-10-16 13:00:00'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $meeting->refresh();
        $this->assertSame('Obyektə baxış (köçürüldü)', $meeting->title);
        $this->assertSame('2026-10-16 12:00', $meeting->starts_at->format('Y-m-d H:i'));

        // Silmə — modalın «Sil» düyməsi.
        Livewire::test(Calendar::class)
            ->callAction('editMeeting', arguments: ['meeting' => $meeting->id, 'delete' => true])
            ->assertHasNoActionErrors();

        $this->assertNull(Meeting::find($meeting->id));
    }

    public function test_validation_rejects_an_end_before_the_start(): void
    {
        $this->asStaff('owner');

        Livewire::test(Calendar::class)
            ->callAction('createMeeting', data: [
                'project_id' => $this->studio->project->id,
                'title' => 'Səhv vaxt',
                'starts_at' => '2026-10-15 12:00:00',
                'ends_at' => '2026-10-15 11:00:00',
            ])
            ->assertHasActionErrors(['ends_at']);

        $this->assertSame(0, Meeting::where('title', 'Səhv vaxt')->count());
    }

    public function test_an_own_projects_role_cannot_open_a_foreign_projects_meeting(): void
    {
        $foreign = value(fn () => Meeting::create([
            'project_id' => $this->studio->otherProject->id,
            'title' => 'Yad layihənin görüşü',
            'starts_at' => now()->addDay(),
        ]));

        $this->asStaff('designer');

        // Sorğu üzvlük süzgəcindən keçir, yad görüş TAPILMIR. Əvvəl bu
        // xəta brauzerə ümumi «Error» pəncərəsi kimi çıxırdı; indi admin
        // izahlı bildiriş görür, modal isə ümumiyyətlə açılmır (yad görüşün
        // məlumatı formaya doldurulmur).
        Livewire::test(Calendar::class)
            ->mountAction('editMeeting', ['meeting' => $foreign->id])
            ->assertNotified('Qeyd tapılmadı')
            ->assertSet('mountedActions', [])
            ->assertDontSee('Yad layihənin görüşü');
    }

    public function test_a_view_only_role_sees_no_create_button(): void
    {
        // Mühasib: Layihələr = Baxış — görüş yarada bilmir.
        $accountant = $this->asStaff('accountant');

        if ($accountant->can('create', Meeting::class)) {
            $this->markTestSkipped('Mühasibin matrisdə görüş yaratmaq hüququ var.');
        }

        Livewire::test(Calendar::class)->assertActionHidden('createMeeting');
    }

    /**
     * «Görüşlər» modulu silindi (sahibkar, 2026-10-22) — görüşlər YALNIZ
     * təqvimdən idarə olunur, ona görə köhnə resursun HƏR sahəsi təqvimin
     * modalında olmalıdır: layihə, başlıq, vaxt, yer, onlayn keçid,
     * iştirakçılar, protokol keçidi, qeydlər.
     */
    public function test_every_meeting_field_is_managed_from_the_calendar(): void
    {
        $owner = $this->asStaff('owner');
        $designer = $this->studio->user('designer');

        Livewire::test(Calendar::class)
            ->callAction('createMeeting', data: [
                'project_id' => $this->studio->project->id,
                'title' => 'Tam görüş',
                'starts_at' => '2026-11-03 10:00:00',
                'ends_at' => '2026-11-03 11:30:00',
                'location' => 'Ofis, 2-ci mərtəbə',
                'online_link' => 'https://meet.test/abc',
                'participants' => [$owner->id, $designer->id],
                'recording_link' => 'https://rec.test/protokol',
                'notes' => 'Eskizləri gətirmək',
            ])
            ->assertHasNoActionErrors();

        $meeting = Meeting::where('title', 'Tam görüş')->sole();
        $this->assertSame('Ofis, 2-ci mərtəbə', $meeting->location);
        $this->assertSame('https://meet.test/abc', $meeting->online_link);
        $this->assertSame([$owner->id, $designer->id], array_map('intval', $meeting->participants));
        $this->assertSame('https://rec.test/protokol', $meeting->recording_link);
        $this->assertSame('Eskizləri gətirmək', $meeting->notes);
        $this->assertSame('2026-11-03 11:30', $meeting->ends_at->format('Y-m-d H:i'));

        Livewire::test(Calendar::class)
            ->mountAction('editMeeting', ['meeting' => $meeting->id])
            ->assertActionDataSet([
                'location' => 'Ofis, 2-ci mərtəbə',
                'participants' => [$owner->id, $designer->id],
                'notes' => 'Eskizləri gətirmək',
            ])
            ->setActionData([
                'project_id' => $this->studio->otherProject->id,
                'location' => 'Obyekt',
                'online_link' => null,
                'participants' => [$designer->id],
                'recording_link' => 'https://rec.test/yeni',
                'notes' => 'Yeniləndi',
            ])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $meeting->refresh();
        $this->assertSame($this->studio->otherProject->id, $meeting->project_id);
        $this->assertSame('Obyekt', $meeting->location);
        $this->assertNull($meeting->online_link);
        $this->assertSame([$designer->id], array_map('intval', $meeting->participants));
        $this->assertSame('https://rec.test/yeni', $meeting->recording_link);
        $this->assertSame('Yeniləndi', $meeting->notes);
    }

    public function test_the_meetings_module_is_gone_and_links_point_to_the_calendar(): void
    {
        $this->assertFileDoesNotExist(app_path('Filament/Resources/MeetingResource.php'));
        $this->assertFalse(Route::has('filament.app.resources.meetings.index'));
        $this->assertFalse(Route::has('filament.app.resources.meetings.edit'));

        $this->asStaff('owner');
        $meeting = Meeting::create([
            'project_id' => $this->studio->project->id,
            'title' => 'Keçidli görüş',
            'starts_at' => '2026-10-20 10:00:00',
        ]);

        // Təqvim lentindəki ehtiyat keçid də, bildiriş keçidi də təqvimin
        // redaktə modalını açır.
        $events = $this->getJson(route('calendar.events', ['start' => '2026-10-01', 'end' => '2026-10-31']))->json();
        $event = collect($events)->firstWhere('extendedProps.meetingId', $meeting->id);
        $this->assertSame(Calendar::meetingUrl($meeting), $event['url']);

        // Filament-in `?action=` / `?actionArguments=` mexanizmi səhifə açılan
        // kimi modalı açır.
        $url = urldecode(Calendar::meetingUrl($meeting));
        $this->assertStringContainsString('action=editMeeting', $url);
        $this->assertStringContainsString('actionArguments[meeting]='.$meeting->id, $url);
        $this->get(Calendar::meetingUrl($meeting))->assertOk();
    }

    private function asStaff(string $role): User
    {
        $user = $this->studio->user($role);

        $this->flushSession();
        while (SupportRedirects::$redirectorCacheStack !== []) {
            app()->instance('redirect', array_pop(SupportRedirects::$redirectorCacheStack));
        }

        AccessMatrix::flushCache();
        $this->actingAs($user);
        Filament::setCurrentPanel('app');

        return $user;
    }
}
