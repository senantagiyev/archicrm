<?php

namespace Tests\Feature;

use App\Models\Translation;
use Database\Seeders\TranslationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * İctimai səhifələrin (landing, /giris, /portal/login) az/ru/en lokallaşdırılması:
 * dil portaldakı ilə eyni mexanizmlə seçilir (POST /locale → sessiya → SetLocale),
 * mətnlər «public» qrupundan gəlir, açar yoxdursa AZ ehtiyat mətni görünür.
 */
class PublicPagesLocalizationTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['/', '/giris', '/portal/login'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TranslationSeeder::class);
    }

    public function test_landing_renders_in_each_locale(): void
    {
        $expected = [
            'az' => ['<title>Archi CRM — Dizayn bürosu üçün idarəetmə sistemi</title>', 'Daha güclü əlaqələr.<br>Daha böyük layihələr.', 'Müəllif nəzarəti', 'İmkanlar'],
            'ru' => ['<title>Archi CRM — система управления для дизайн-бюро</title>', 'Крепче связи.<br>Крупнее проекты.', 'Авторский надзор', 'Возможности', 'СПАЛЬНЯ'],
            'en' => ['<title>Archi CRM — management system for design studios</title>', 'Stronger ties.<br>Bigger projects.', 'Design supervision', 'Features', 'BEDROOM'],
        ];

        foreach ($expected as $locale => $strings) {
            $response = $this->withSession(['locale' => $locale])->get('/')
                ->assertOk()
                ->assertSee('<html lang="'.$locale.'"', false)
                ->assertSee(route('entry'), false);

            foreach ($strings as $string) {
                $response->assertSee($string, false);
            }
        }

        $this->withSession(['locale' => 'ru'])->get('/')
            ->assertDontSee('Müştəri portalı')
            ->assertDontSee('YATAQ OTAĞI');
    }

    public function test_entry_renders_in_each_locale_without_staff_login(): void
    {
        $expected = [
            'az' => ['<title>Müştəri portalı — Archi CRM</title>', 'Portala daxil ol', 'Sifarişçi üçün'],
            'ru' => ['<title>Клиентский портал — Archi CRM</title>', 'Войти в портал', 'Для заказчика'],
            'en' => ['<title>Client portal — Archi CRM</title>', 'Sign in to the portal', 'For clients'],
        ];

        foreach ($expected as $locale => $strings) {
            $response = $this->withSession(['locale' => $locale])->get('/giris')
                ->assertOk()
                ->assertSee('<html lang="'.$locale.'"', false)
                ->assertSee('href="'.route('portal.login').'"', false)
                ->assertDontSee('Büro komandası')
                ->assertDontSee(route('filament.app.auth.login'), false);

            foreach ($strings as $string) {
                $response->assertSee($string, false);
            }
        }
    }

    public function test_layout_chrome_follows_the_locale_on_all_public_pages(): void
    {
        $chrome = [
            'az' => ['Əsas məzmuna keç', 'Dil seçimi'],
            'ru' => ['Перейти к основному содержанию', 'Выбор языка', 'Система управления для архитектурного бюро'],
            'en' => ['Skip to main content', 'aria-label="Language"', 'Management system for architecture studios'],
        ];

        foreach (self::PAGES as $url) {
            foreach ($chrome as $locale => $strings) {
                $response = $this->withSession(['locale' => $locale])->get($url)
                    ->assertOk()
                    ->assertSee('<html lang="'.$locale.'"', false);

                foreach ($strings as $string) {
                    $response->assertSee($string, false);
                }
            }
        }
    }

    public function test_language_switcher_is_present_on_every_public_page(): void
    {
        foreach (self::PAGES as $url) {
            $html = $this->withSession(['locale' => 'ru'])->get($url)->assertOk()->getContent();

            $this->assertStringContainsString('<form class="hdr-lang" method="post" action="'.route('locale.switch').'"', $html, $url);
            $this->assertStringContainsString('name="_token"', $html, $url);

            foreach (['az', 'ru', 'en'] as $locale) {
                $this->assertStringContainsString('name="locale" value="'.$locale.'" lang="'.$locale.'"', $html, $url);
            }

            // Yalnız cari dil işarələnir.
            $this->assertSame(1, substr_count($html, 'aria-current="true"'), $url);
            $this->assertMatchesRegularExpression('/value="ru"[^>]*is-current[^>]*aria-current="true"/s', $html, $url);
        }
    }

    public function test_switcher_posts_to_the_existing_locale_route_and_returns_to_the_page(): void
    {
        $this->from('/giris')
            ->post(route('locale.switch'), ['locale' => 'en'])
            ->assertRedirect('/giris')
            ->assertSessionHas('locale', 'en');

        $this->get('/giris')->assertSee('<html lang="en"', false)->assertSee('Sign in to the portal');

        // Naməlum dil sessiyanı dəyişmir.
        $this->post(route('locale.switch'), ['locale' => 'de'])->assertSessionHas('locale', 'en');
    }

    public function test_missing_key_falls_back_to_azerbaijani(): void
    {
        Translation::where('group', 'public')->where('key', 'entry.title')->get()->each->delete();

        $this->withSession(['locale' => 'ru'])->get('/giris')
            ->assertOk()
            ->assertSee('<html lang="ru"', false)
            ->assertSee('Layihəniz haqqında hər şey bir yerdə.')
            ->assertSee('Для заказчика')
            ->assertDontSee('public.entry.title');
    }

    public function test_empty_translation_falls_back_to_azerbaijani(): void
    {
        $row = Translation::where('group', 'public')->where('key', 'entry.eyebrow')->firstOrFail();
        $row->setTranslation('value', 'en', '')->save();

        $this->withSession(['locale' => 'en'])->get('/giris')
            ->assertOk()
            ->assertSee('Sifarişçi üçün')
            ->assertSee('Sign in to the portal');
    }

    public function test_pages_render_azerbaijani_when_no_translations_are_seeded(): void
    {
        Translation::query()->where('group', 'public')->get()->each->delete();

        $this->withSession(['locale' => 'en'])->get('/')
            ->assertOk()
            ->assertSee('<html lang="en"', false)
            ->assertSee('Dizayn bürosu üçün idarəetmə sistemi')
            ->assertDontSee('public.landing.');

        $this->withSession(['locale' => 'en'])->get('/giris')
            ->assertOk()
            ->assertSee('Portala daxil ol')
            ->assertDontSee('public.entry.');
    }

    public function test_seeder_keeps_admin_edits_and_only_fills_empty_locales(): void
    {
        $row = Translation::where('group', 'public')->where('key', 'entry.eyebrow')->firstOrFail();
        $row->setTranslation('value', 'ru', 'Для клиента (админ)')->setTranslation('value', 'en', '')->save();

        $this->seed(TranslationSeeder::class);

        $row->refresh();
        $this->assertSame('Для клиента (админ)', $row->getTranslation('value', 'ru', false));
        $this->assertSame('For clients', $row->getTranslation('value', 'en', false));
        $this->assertSame(1, Translation::where('group', 'public')->where('key', 'entry.eyebrow')->count());
    }
}
