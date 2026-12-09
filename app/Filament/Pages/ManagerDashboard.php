<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Widgets\CallStatsOverview;
use App\Filament\Widgets\CounsellorSessionsWidget;
use App\Filament\Widgets\DepartmentWorkloadChart;
use App\Filament\Widgets\ManagerStatsOverview;
use App\Filament\Widgets\OverdueCallsByLiaisonChart;
use App\Filament\Widgets\OverdueCallsWidget;
use App\Filament\Widgets\ServiceUsersNeedingSupport;
use Filament\Pages\Dashboard;
use Filament\Widgets\Widget;

final class ManagerDashboard extends Dashboard
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-briefcase';

    protected static ?string $navigationLabel = 'Manager Dashboard';

    protected static ?string $title = 'Manager Dashboard';

    protected static string $routePath = 'manager-dashboard';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        return $user->is_system_admin || $user->hasAnyRole(['manager', 'admin', 'super_admin']);
    }

    /**
     * Most urgent first: risks and backlogs, the people behind them, how the call service is keeping up,
     * where the work sits (two charts side by side), the overdue calls themselves, then counsellors.
     *
     * @return array<class-string<Widget>>
     */
    public function getWidgets(): array
    {
        return [
            ManagerStatsOverview::class,
            ServiceUsersNeedingSupport::class,
            CallStatsOverview::class,
            OverdueCallsByLiaisonChart::class,
            DepartmentWorkloadChart::class,
            OverdueCallsWidget::class,
            CounsellorSessionsWidget::class,
        ];
    }

    public function getColumns(): int
    {
        return 2;
    }
}
