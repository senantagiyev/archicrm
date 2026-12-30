<?php

namespace Tests\Feature;

use App\Filament\Auth\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * 2026-12-30: bir dəfə səhv parol yazılandan sonra düzgün parol da qəbul
 * olunmurdu — reCAPTCHA token-i birdəfəlikdir, forma isə köhnəsini göndərirdi.
 */
class StaffLoginCaptchaRetryTest extends TestCase
{
    use RefreshDatabase;

    private string $email;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.recaptcha.site_key' => 'site', 'services.recaptcha.secret_key' => 'secret']);

        // Google kimi: hər token yalnız bir dəfə keçərlidir.
        $used = [];
        Http::fake(['www.google.com/*' => function ($request) use (&$used) {
            $token = $request['response'];
            $fresh = ! isset($used[$token]);
            $used[$token] = true;

            return Http::response($fresh
                ? ['success' => true, 'score' => 0.9]
                : ['success' => false, 'error-codes' => ['timeout-or-duplicate']]);
        }]);

        $this->email = StudioWorld::make('login')->user('owner')->email;
    }

    public function test_a_wrong_password_drops_the_spent_token_and_a_retry_succeeds(): void
    {
        $login = Livewire::test(Login::class)
            ->set('data.email', $this->email)
            ->set('data.password', 'yanlis-parol')
            ->set('data.captcha_token', 'token-1')
            ->call('authenticate')
            ->assertHasErrors('data.email')
            ->assertSet('data.captcha_token', null)
            ->assertDispatched('recaptcha-refresh');

        $this->assertGuest();

        // Brauzer hadisəyə cavab olaraq təzə token yazır.
        $login->set('data.password', 'secret123')
            ->set('data.captcha_token', 'token-2')
            ->call('authenticate')
            ->assertHasNoErrors()
            ->assertNotDispatched('recaptcha-refresh');

        $this->assertAuthenticated();
    }

    public function test_a_rejected_token_shows_the_error_outside_wire_ignore_and_never_signs_in(): void
    {
        $html = Livewire::test(Login::class)
            ->set('data.email', $this->email)
            ->set('data.password', 'secret123')
            ->call('authenticate')
            ->assertHasErrors('data.captcha_token')
            ->assertDispatched('recaptcha-refresh')
            ->html();

        $this->assertGuest();
        // Token dinləyicisi boş elementdir — xəta onun İÇİNDƏ deyil, sonra gəlir.
        $this->assertMatchesRegularExpression('/recaptcha-refresh\.window="refresh\(\)"\s*><\/div>.*role="alert"/s', $html);
    }
}
