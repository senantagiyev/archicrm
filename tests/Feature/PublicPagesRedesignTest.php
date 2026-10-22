<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * İctimai səhifələrin yenidən dizaynı (landing, /giris, /portal/login):
 * şriftlər öz serverimizdən gəlir, proqressiv inkişaf bayrağı yerindədir,
 * login forması və reCAPTCHA axını toxunulmaz qalıb.
 */
class PublicPagesRedesignTest extends TestCase
{
    public function test_public_pages_do_not_load_google_fonts(): void
    {
        foreach (['/', '/giris', route('portal.login')] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertDontSee('fonts.googleapis.com', false)
                ->assertDontSee('fonts.gstatic.com', false);
        }
    }

    public function test_pages_start_as_no_js_and_share_the_public_layout(): void
    {
        foreach (['/' => 'landing', '/giris' => 'entry', route('portal.login') => 'login'] as $url => $page) {
            $this->get($url)
                ->assertOk()
                ->assertSee('class="no-js"', false)
                ->assertSee('data-page="'.$page.'"', false)
                ->assertSee('href="#main"', false)
                ->assertSee('id="main"', false);
        }
    }

    public function test_landing_keeps_title_and_has_the_process_steps(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('<title>Archi CRM — Dizayn bürosu üçün idarəetmə sistemi</title>', false)
            ->assertSee('data-loader', false)
            ->assertSeeInOrder(['Brif', 'Konsept', 'Smeta', 'Təsdiq', 'Müəllif nəzarəti'])
            ->assertSee(route('entry'), false);
    }

    public function test_entry_links_only_to_the_client_login(): void
    {
        $this->get('/giris')
            ->assertOk()
            ->assertSee('Portala daxil ol')
            ->assertSee(route('portal.login'), false)
            ->assertDontSee('Büro komandası')
            ->assertDontSee(route('filament.app.auth.login'), false)
            // loader yalnız landing-dədir
            ->assertDontSee('data-loader-el', false);
    }

    public function test_login_forms_keep_their_contract(): void
    {
        $response = $this->get(route('portal.login'))->assertOk();

        $response->assertSee('action="'.route('portal.login.password').'"', false)
            ->assertSee('action="'.route('portal.login-link').'"', false)
            ->assertSee('name="email"', false)
            ->assertSee('name="password"', false)
            ->assertSee('name="remember"', false)
            ->assertSee('name="mode" value="password"', false)
            ->assertSee('name="mode" value="link"', false)
            ->assertSee('data-login-tab="password"', false)
            ->assertSee('data-login-panel="link"', false)
            ->assertSee('data-recaptcha-form', false)
            ->assertSee(route('entry'), false);

        // Formalar serverdə gizlədilmir — JS-siz hər ikisi işləyir.
        $this->assertDoesNotMatchRegularExpression('/data-login-panel="(password|link)"[^>]*\bhidden\b/', $response->getContent());
    }

    public function test_login_shows_recaptcha_note_and_token_fields_when_key_is_set(): void
    {
        config(['services.recaptcha.site_key' => 'test-site']);

        $this->get(route('portal.login'))
            ->assertOk()
            ->assertSee('Bu sayt Google reCAPTCHA ilə qorunur.')
            ->assertSee('name="g-recaptcha-response" data-recaptcha-token', false);
    }

    public function test_login_keeps_old_email_status_and_errors(): void
    {
        $this->withSession([
            'status' => 'Link göndərildi.',
            '_old_input' => ['mode' => 'link', 'email' => 'musteri@example.test'],
        ])->get(route('portal.login'))
            ->assertOk()
            ->assertSee('Link göndərildi.')
            ->assertSee('value="musteri@example.test"', false);
    }
}
