<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Pages\ApiTokens;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Auth\Register;
use App\Filament\Pages\CounsellorDashboard;
use App\Filament\Pages\EditProfile;
use App\Filament\Pages\LiaisonDashboard;
use App\Filament\Pages\ManagerDashboard;
use App\Filament\Pages\Reception;
use App\Filament\Pages\Tenancy\EditOrganization;
use App\Filament\Pages\Tenancy\RegisterOrganization;
use App\Filament\Resources\PeopleResource;
use App\Http\Middleware\EnsureVolunteerWorkHours;
use App\Http\Middleware\SyncSpatiePermissionsTeamId;
use App\Livewire\App\PhoneCalls\CallEndedNotesPrompt;
use App\Livewire\App\Reception\IncomingReceptionCallPrompt;
use App\Models\Donation;
use App\Models\People;
use App\Models\Team;
use App\Models\User;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use DiogoGPinto\AuthUIEnhancer\AuthUIEnhancerPlugin;
use Exception;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\Size;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Joaopaulolndev\FilamentGeneralSettings\FilamentGeneralSettingsPlugin;
use Laravel\Jetstream\Features;
use Openplain\FilamentShadcnTheme\Color;

final class AppPanelProvider extends PanelProvider
{
    /**
     * Perform post-registration booting of components.
     */
    public function boot(): void
    {
        Action::configureUsing(fn (Action $action): Action => $action->size(Size::Small)->iconPosition('before'));
        Section::configureUsing(fn (Section $section): Section => $section->compact());
        Table::configureUsing(fn (Table $table): Table => $table);
    }

    /**
     * Configure the Filament admin panel.
     *
     * @throws Exception
     */
    public function panel(Panel $panel): Panel
    {
        $panel
            ->default()
            ->id('app')
            // ->path('app')
            // ->domain('app.'.parse_url((string) config('app.url'))['host'])
            ->homeUrl(fn (): ?string => self::homeUrl())
            ->brandName('Spinneyhill')
            ->tenant(Team::class, slugAttribute: 'slug', ownershipRelationship: 'team')
            ->tenantMiddleware([
                SyncSpatiePermissionsTeamId::class,
            ], isPersistent: true)
            // ->tenantRegistration(RegisterOrganization::class)
            // ->tenantProfile(EditOrganization::class)
            ->plugins([
                FilamentShieldPlugin::make()
                    ->scopeToTenant(true)
                    ->tenantRelationshipName('team')
                    ->tenantOwnershipRelationshipName('team')
                    ->navigationGroup('Settings'),
                AuthUIEnhancerPlugin::make()
                    ->showEmptyPanelOnMobile(true)
                    ->formPanelPosition('right')
                    ->formPanelWidth('40%')
            // ->emptyPanelBackgroundImageOpacity('100%')
            // ->emptyPanelBackgroundImageUrl('https://images.pexels.com/photos/466685/pexels-photo-466685.jpeg?auto=compress&cs=tinysrgb&w=1260&h=750&dpr=2')
                    ->emptyPanelBackgroundImageUrl(asset('images/spinney_bg.png')),
                FilamentGeneralSettingsPlugin::make()
                    ->canAccess(fn (): bool => auth()->user()->id === 1)
                    ->setSort(3)
                    ->setIcon('heroicon-o-cog')
                    ->setNavigationGroup('Settings')
                    ->setTitle('General Settings')
                    ->setNavigationLabel('General Settings'),
                // KnowledgeBaseCompanionPlugin::make()
                //     ->knowledgeBasePanelId('knowledge-base'), // TODO: Re-enable when guava/filament-knowledge-base supports Laravel 13
            ])
            ->login(Login::class)
//            ->registration(Register::class)
            ->passwordReset()
        //    ->emailVerification()
            ->databaseNotifications()
            ->brandLogoHeight('2.6rem')
            // ->brandLogo(fn (): View|Factory => view('filament.app.logo'))
            ->viteTheme('resources/css/app.css')
            ->colors([
                // 'primary' => [
                //     50 => 'oklch(0.969 0.016 293.756)',
                //     100 => 'oklch(0.943 0.028 294.588)',
                //     200 => 'oklch(0.894 0.055 293.283)',
                //     300 => 'oklch(0.811 0.101 293.571)',
                //     400 => 'oklch(0.709 0.159 293.541)',
                //     500 => 'oklch(0.606 0.219 292.717)',
                //     600 => 'oklch(0.541 0.247 293.009)',
                //     700 => 'oklch(0.491 0.241 292.581)',
                //     800 => 'oklch(0.432 0.211 292.759)',
                //     900 => 'oklch(0.380 0.178 293.745)',
                //     950 => 'oklch(0.283 0.135 291.089)',
                //     'DEFAULT' => 'oklch(0.541 0.247 293.009)',
                // ],
                'primary' => Color::Default,
            ])
            ->navigationGroups([
                'Workspace',
                'Liaison',
                'Service Users',
                'Appointments',
                'Settings',
            ])
            ->viteTheme('resources/css/filament/app/theme.css')
            ->font('Inter')
            ->userMenuItems([
                Action::make('profile')
                    ->label('Profile')
                    ->icon('heroicon-m-user-circle')
                    ->url(fn (): string => $this->shouldRegisterMenuItem()
                        ? EditProfile::getUrl()
                        : url($panel->getPath())),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->discoverClusters(in: app_path('Filament/Clusters'), for: 'App\\Filament\\Clusters')
            ->readOnlyRelationManagersOnResourceViewPagesByDefault(false)
            ->pages([
                EditProfile::class,
                ApiTokens::class,
                LiaisonDashboard::class,
            ])
            ->spa()
            ->breadcrumbs(true)
            ->sidebarCollapsibleOnDesktop()
            ->navigationGroups([
                NavigationGroup::make()
                    ->label('Tasks')
                    ->icon('heroicon-o-shopping-cart'),
            ])
            ->navigationItems([
                NavigationItem::make('Donors')
                    ->group('Workspace')
                    ->icon('heroicon-o-gift')
                    ->sort(3)
                    ->visible(fn (): bool => (auth()->user()?->can('viewAny', Donation::class) ?? false) && (auth()->user()?->can('viewAny', People::class) ?? false))
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.app.resources.people.index') && request()->query('activeTab') === 'donors')
                    ->url(fn (): ?string => Filament::getTenant() ? PeopleResource::getUrl('index', ['activeTab' => 'donors']) : null)
                    ->badge(fn (): ?string => PeopleResource::getDonorsBadge()),
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authGuard('web')
            ->authPasswordBroker('users')
            ->authMiddleware([
                Authenticate::class,
                EnsureVolunteerWorkHours::class,
            ])
            ->renderHook(
                PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE,
                fn (): string => Blade::render('@env(\'local\')<x-login-link email="manuk.minasyan1@gmail.com" redirect-url="'.url('/').'" />@endenv'),
            )
            // ->renderHook(
            //     PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE,
            //     fn (): View|Factory => view('filament.auth.social_login_buttons')
            // )
            // ->renderHook(
            //     PanelsRenderHook::AUTH_REGISTER_FORM_BEFORE,
            //     fn (): View|Factory => view('filament.auth.social_login_buttons')
            // )
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): View|Factory => view('filament.app.analytics')
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => CallEndedNotesPrompt::shouldRender() ? Blade::render('<livewire:app.phone-calls.call-ended-notes-prompt />') : '',
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => IncomingReceptionCallPrompt::shouldRender() ? Blade::render('<livewire:app.reception.incoming-reception-call-prompt />') : '',
            );

        if (Features::hasApiFeatures()) {
            $panel->userMenuItems([
                Action::make('api_tokens')
                    ->label('API Tokens')
                    ->icon('heroicon-o-key')
                    ->url(fn (): string => $this->shouldRegisterMenuItem()
                        ? ApiTokens::getUrl()
                        : url($panel->getPath())),
            ]);
        }

        return $panel;
    }

    public function shouldRegisterMenuItem(): bool
    {
        return Auth::user()?->hasVerifiedEmail() ?? false;
    }

    /**
     * Send managers and liaisons to their dashboard. Anyone else gets null, which makes Filament
     * fall back to the first navigation item they can open.
     */
    private static function homeUrl(): ?string
    {
        if (! Filament::getTenant()) {
            return url('/');
        }

        $user = Auth::user();

        return match (true) {
            $user instanceof User && $user->isReceptionOnly() => Reception::getUrl(),
            ManagerDashboard::canAccess() => ManagerDashboard::getUrl(),
            $user instanceof User && $user->isLimitedToOwnClients() => CounsellorDashboard::getUrl(),
            LiaisonDashboard::canAccess() => LiaisonDashboard::getUrl(),
            default => null,
        };
    }
}
