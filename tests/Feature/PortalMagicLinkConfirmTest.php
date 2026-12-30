<?php

namespace Tests\Feature;

use App\Notifications\BriefPresented;
use App\Notifications\PortalLoginLink;
use App\Services\Portal\InvitationService;
use Database\Seeders\TranslationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * 2026-12-30: müştəri portala girə bilmədi.
 *  1. Gmail məktubdakı linki özü açır — birdəfəlik link bununla yanmamalıdır.
 *  2. Brif məktubundakı düymə giriş səhifəsinə aparır, məktub isə necə daxil
 *     olmağı demirdi.
 */
class PortalMagicLinkConfirmTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $studio;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TranslationSeeder::class);
        $this->studio = StudioWorld::make('magic');
        Notification::fake();
    }

    private function link(): string
    {
        app(InvitationService::class)->sendLoginLink($this->studio->portalUser);

        return Notification::sent($this->studio->portalUser, PortalLoginLink::class)->last()->link;
    }

    public function test_a_mail_scanner_opening_the_link_does_not_spend_it(): void
    {
        $user = $this->studio->portalUser;
        $link = $this->link();

        // Skaner linki müştəridən əvvəl iki dəfə açır.
        foreach ([1, 2] as $visit) {
            $response = $this->get($link)
                ->assertOk()
                ->assertSee('Salam, '.$user->name)
                ->assertSee('data-magic-confirm', false);
            $this->assertStringContainsString('no-store', (string) $response->headers->get('cache-control'));
            $this->assertGuest('customer');
        }
        $this->assertNotNull($user->fresh()->magic_token);
        $this->assertNull($user->fresh()->last_login_at);

        $this->post($link)->assertRedirect(route('portal.home'));
        $this->assertAuthenticatedAs($user, 'customer');
        $this->assertNull($user->fresh()->magic_token);
    }

    public function test_the_customer_can_click_the_same_mail_link_again_while_signed_in(): void
    {
        $link = $this->link();
        $this->post($link)->assertRedirect(route('portal.home'));

        $this->get($link)->assertRedirect(route('portal.home'));
    }

    public function test_the_button_needs_a_valid_signature_and_token(): void
    {
        $link = $this->link();

        $this->post(route('portal.magic-login.confirm', ['clientUser' => $this->studio->portalUser->id, 't' => 'x']))->assertForbidden();
        $this->post(preg_replace('/t=[^&]+/', 't=basqa', $link))->assertForbidden();
        $this->post(str_replace('/magic/'.$this->studio->portalUser->id, '/magic/'.$this->studio->secondPortalUser->id, $link))->assertForbidden();

        $this->travel(31)->minutes();
        $this->post($link)->assertForbidden();
        $this->assertGuest('customer');
    }

    public function test_the_brief_mail_explains_how_to_sign_in(): void
    {
        $user = $this->studio->portalUser;
        $brief = $this->studio->project->fresh()->brief
            ?? $this->studio->project->briefs()->create(['status' => 'sent']);
        $text = fn (): string => implode("\n", (new BriefPresented($brief))->toMail($user->fresh())->outroLines);

        // Yalnız link ilə girən müştəriyə şifrədən danışmırıq.
        $this->assertStringContainsString('Link ilə', $text());
        $this->assertStringContainsString($user->email, $text());
        $this->assertStringNotContainsString('menecerinizin verdiyi şifrə', $text());

        $user->update(['password' => 'Gizli-Sifre-123']);
        $this->assertStringContainsString('menecerinizin verdiyi şifrə', $text());
        $this->assertStringContainsString('Link ilə', $text());
        $this->assertStringNotContainsString('Gizli-Sifre-123', $text());
    }
}
