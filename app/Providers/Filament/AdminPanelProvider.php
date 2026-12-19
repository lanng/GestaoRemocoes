<?php

namespace App\Providers\Filament;

use App\Filament\Widgets\ActionableIntegrations;
use App\Filament\Widgets\OpenCiots;
use App\Http\Middleware\RedirectAdminToNewUi;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Assets\Css;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->defaultThemeMode(ThemeMode::Light)
            ->brandLogo(asset('images/logotem.png'))
            ->favicon(asset('images/logotem.png'))
            ->id('admin')
            ->path('admin')
            ->sidebarCollapsibleOnDesktop(fn (): bool => request()->routeIs('filament.admin.resources.registers.index'))
            ->login()
            ->colors([
                'primary' => Color::Amber,
                'success' => Color::Green,
                'warning' => Color::Yellow,
                'danger' => Color::Red,
                'available' => Color::hex('#5E07D9'),
                'invoiced' => Color::hex('#7B57AD'),
                'waiting' => Color::Gray,
                'collected' => Color::hex('#07D93A'),
            ])
            ->assets([
                Css::make('integration-inbox-alerts', resource_path('css/filament/integration-inbox-alerts.css')),
                Css::make('registers-spreadsheet-column-widths', resource_path('css/filament/registers-spreadsheet.css')),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->navigationGroups([
                'Emissões',
                'Financeiro',
                'Cadastro',
                'Sistema',
            ])
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                OpenCiots::class,
                ActionableIntegrations::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                RedirectAdminToNewUi::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
