<?php

namespace Tests\Feature;

use App\Models\ClientUser;
use App\Models\Translation;
use Database\Seeders\TranslationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * Yenidən dizayn olunmuş /portal/login: axın UÇDAN-UCA əvvəlki kimi işləyir —
 * şifrə ilə uğur / uğursuzluq, link sorğusu, xətanın DÜZGÜN tabda göstərilməsi,
 * sehrli link — və səhifənin çərçivəsi (skip-link, «Geri», menyu) az/ru/en-dədir.
 */
class PortalLoginRedesignFlowTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $studio;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TranslationSeeder::class);
        $this->studio = StudioWorld::make('loginredesign');
        RateLimiter::clear('auth');
    }

    private function accountWithPassword(): ClientUser
    {
        $user = $this->studio->portalUser;
        $user->forceFill(['password' => Hash::make('Test-Sifre-123')])->save();

        return $user->fresh();
    }

    /** Tab seçimini və panellərin aria vəziyyətini HTML-dən oxu. */
    private function assertSelectedTab(string $html, string $mode): void
    {
        $other = $mode === 'password' ? 'link' : 'password';
        $this->assertMatchesRegularExpression('/data-login-tab="'.$mode.'" aria-selected="true" tabindex="0"/', $html);
        $this->assertMatchesRegularExpression('/data-login-tab="'.$other.'" aria-selected="false" tabindex="-1"/', $html);
        $this->assertStringContainsString('const initial = "'.$mode.'"', $html);
    }

    public function test_password_login_succeeds_from_the_redesigned_form(): void
    {
        $user = $this->accountWithPassword();

        $this->get(route('portal.login'))->assertOk();

        $this->post(route('portal.login.password'), [
            'mode' => 'password',
            'email' => $user->email,
            'password' => 'Test-Sifre-123',
            'remember' => '1',
        ])->assertRedirect(route('portal.home'));

        $this->assertAuthenticatedAs($user, 'customer');
        $this->get(route('portal.login'))->assertRedirect(route('portal.home'));
    }

    public function test_failed_password_login_renders_error_on_the_password_tab(): void
    {
        $user = $this->accountWithPassword();

        $response = $this->from(route('portal.login'))->followingRedirects()
            ->post(route('portal.login.password'), [
                'mode' => 'password',
                'email' => $user->email,
                'password' => 'yanlis',
            ]);

        $response->assertOk()
            ->assertSee(t('portal.login_failed'))
            ->assertSee('role="alert" id="login-error"', false);

        $html = $response->getContent();
        $this->assertSelectedTab($html, 'password');
        // E-poçt şifrə formasında qalır, link formasında YOX; xəta sahəyə bağlıdır.
        $this->assertMatchesRegularExpression('/id="pw_email"[^>]*aria-invalid="true" aria-describedby="login-error"[^>]*value="'.preg_quote($user->email, '/').'"/s', $html);
        $this->assertMatchesRegularExpression('/id="link_email"(?![^>]*aria-invalid)[^>]*value=""/s', $html);
        $this->assertGuest('customer');
    }

    public function test_link_request_returns_to_the_link_tab_with_status(): void
    {
        $response = $this->from(route('portal.login'))->followingRedirects()
            ->post(route('portal.login-link'), ['mode' => 'link', 'email' => $this->studio->portalUser->email]);

        $response->assertOk()->assertSee(t('portal.login_link_sent'))->assertSee('role="status"', false);
        $this->assertSelectedTab($response->getContent(), 'link');
        $this->assertNotNull($this->studio->portalUser->fresh()->magic_token);
    }

    public function test_link_form_error_is_shown_on_the_link_tab(): void
    {
        config(['services.recaptcha.site_key' => 'site', 'services.recaptcha.secret_key' => 'secret']);

        $response = $this->from(route('portal.login'))->followingRedirects()
            ->post(route('portal.login-link'), ['mode' => 'link', 'email' => 'yox@example.test']);

        $response->assertOk()->assertSee(t('portal.captcha_failed'));
        $html = $response->getContent();
        $this->assertSelectedTab($html, 'link');
        $this->assertMatchesRegularExpression('/id="link_email"[^>]*aria-invalid="true"[^>]*value="yox@example.test"/s', $html);
        // reCAPTCHA axını: token sahəsi hər iki formada, skript yalnız açar olanda.
        $this->assertSame(2, substr_count($html, 'name="g-recaptcha-response" data-recaptcha-token'));
        $this->assertStringContainsString("grecaptcha.execute(key, { action: 'portal_login' })", $html);
    }

    public function test_recaptcha_script_is_not_loaded_without_a_site_key(): void
    {
        config(['services.recaptcha.site_key' => null]);

        $this->get(route('portal.login'))->assertOk()
            ->assertDontSee('google.com/recaptcha', false)
            ->assertDontSee('data-recaptcha-token', false);
    }

    public function test_magic_link_flow_is_untouched(): void
    {
        $user = $this->studio->portalUser;
        $plain = 'qa-token-'.str_repeat('b', 30);
        $user->forceFill(['magic_token' => hash('sha256', $plain)])->save();

        $this->post(URL::temporarySignedRoute('portal.magic-login', now()->addHour(), ['clientUser' => $user->id, 't' => $plain]))
            ->assertRedirect(route('portal.home'));
        $this->assertAuthenticatedAs($user, 'customer');
    }

    /** @return array<string, array{string, string, string, string}> */
    public static function locales(): array
    {
        return [
            'az' => ['az', 'Əsas məzmuna keç', 'Geri', 'Müştəri portalı'],
            'ru' => ['ru', 'Перейти к основному содержанию', 'Назад', 'Клиентский портал'],
            'en' => ['en', 'Skip to main content', 'Back', 'Client portal'],
        ];
    }

    #[DataProvider('locales')]
    public function test_login_chrome_is_localized(string $locale, string $skip, string $back, string $eyebrow): void
    {
        $response = $this->withSession(['locale' => $locale])->get(route('portal.login'))->assertOk();

        $response->assertSee('<html lang="'.$locale.'"', false)
            ->assertSee('<a class="skip" href="#main">'.$skip.'</a>', false)
            ->assertSee('<span class="roll-a">'.$back.'</span>', false)
            ->assertSee($eyebrow);

        if ($locale !== 'az') {
            $response->assertDontSee('Əsas məzmuna keç')->assertDontSee('>Geri<', false);
        }
    }

    public function test_missing_translation_rows_fall_back_to_azerbaijani_not_raw_keys(): void
    {
        Translation::where('group', 'portal')->whereIn('key', ['skip_to_content', 'back'])->delete();

        $this->withSession(['locale' => 'en'])->get(route('portal.login'))->assertOk()
            ->assertSee('Əsas məzmuna keç')
            ->assertDontSee('portal.skip_to_content')
            ->assertDontSee('portal.back');
    }

    public function test_page_transition_flag_is_scoped_to_target_path(): void
    {
        // <head> skripti köhnə / başqa səhifəyə aid keçid bayrağını qəbul etmir.
        $this->get(route('portal.login'))->assertOk()
            ->assertSee('wf.p === w.location.pathname && Math.abs(Date.now() - wf.t) < 8000', false);
    }
}
