<?php

namespace App\Providers\Filament;

use App\Filament\Auth\Login;
use App\Filament\Pages\Dashboard;
use App\Http\Middleware\SetLocale;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Outerweb\FilamentTranslatableFields\TranslatableFieldsPlugin;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('app')
            // Hidden panel path — configurable via ADMIN_PATH in .env (security by obscurity
            // on top of auth, so bots hammering /admin and /app find nothing).
            ->path(config('app.admin_path'))
            ->login(Login::class)
            ->brandName('ARCHI')
            ->favicon(asset('favicon.svg'))
            ->font('Inter')
            ->colors([
                'primary' => Color::hex('#111111'),
                'warning' => Color::hex('#c88200'),
            ])
            ->viteTheme('resources/css/filament/app/theme.css')
            ->databaseNotifications()
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => view('filament.chat-global-sound')->render(),
            )
            ->renderHook(
                PanelsRenderHook::AUTH_LOGIN_FORM_AFTER,
                fn (): string => view('filament.auth.recaptcha-script')->render(),
            )
            ->plugin(
                TranslatableFieldsPlugin::make()
                    ->supportedLocales([
                        'az' => 'Azərbaycan',
                        'ru' => 'Русский',
                        'en' => 'English',
                    ]),
            )
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            // Sol menyunun qrup sırası (sahibkar, 2026-10-22 bənd 4): «İcmal»
            // qrupsuzdur və həmişə ən yuxarıdadır, sonra iş modulu «Layihələr»,
            // maliyyə aşağıda, «Sistem» ən sonda. Siyahıda olmayan qrup sona,
            // «Sistem»dən sonra düşərdi — ona görə mövcud qrupların hamısı yazılıb.
            ->navigationGroups([
                'Layihələr',
                'CRM',
                'Komanda',
                'Maliyyə',
                'Sistem',
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            // The panel does NOT inherit the `web` middleware group — this array is
            // the whole stack. SetLocale therefore has to be listed here explicitly.
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                SetLocale::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
