<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Widgets\LiaisonTodayStats;
use App\Filament\Widgets\OverdueCallsWidget;
use App\Filament\Widgets\ReceptionCallBacksWidget;
use App\Filament\Widgets\ServiceUsersNeedingSupport;
use App\Filament\Widgets\UpcomingCallsWidget;
use App\Models\Call;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;

final class LiaisonDashboard extends BaseDashboard
{
    protected static ?string $navigationLabel = 'Liaison Dashboard';

    protected static string|\UnitEnum|null $navigationGroup = 'Liaison';

    protected static ?int $navigationSort = 0;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedPhone;

    protected static string $routePath = 'liaison';

    protected static ?string $title = 'Liaison Dashboard';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        return $user->hasAnyRole(['super_admin', 'admin', 'manager', 'liaison', 'volunteer_liaison'])
            || $user->can('page_LiaisonDashboard')
            || $user->can('View:LiaisonDashboard')
            || $user->can('ViewAny:Enquiry')
            || $user->can('viewAny', Call::class);
    }

    /**
     * A liaison's working day from top to bottom: today's figures, callers waiting to be rung back, calls
     * already late, calls coming up, then service users flagged as needing support.
     *
     * @return array<class-string<Widget>>
     */
    public function getWidgets(): array
    {
        return [
            LiaisonTodayStats::class,
            ReceptionCallBacksWidget::class,
            OverdueCallsWidget::class,
            UpcomingCallsWidget::class,
            ServiceUsersNeedingSupport::class,
        ];
    }
}
