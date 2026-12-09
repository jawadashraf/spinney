<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Widgets\CounsellorAppointmentsWidget;
use App\Filament\Widgets\CounsellorTodayStats;
use App\Models\User;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\WidgetConfiguration;

/**
 * A counsellor's day: their figures, today's sessions, past sessions still to record, then the next two weeks.
 * Counsellors and assessors land here after signing in; managers can open it too.
 */
final class CounsellorDashboard extends Dashboard
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|\UnitEnum|null $navigationGroup = 'Appointments';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Counsellor dashboard';

    protected static ?string $title = 'Counsellor dashboard';

    protected static string $routePath = 'counsellor';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasAnyRole(['counselor', 'assessor']) || $user->managesAppointments());
    }

    /**
     * @return array<class-string|WidgetConfiguration>
     */
    public function getWidgets(): array
    {
        return [
            CounsellorTodayStats::class,
            CounsellorAppointmentsWidget::make(['list' => CounsellorAppointmentsWidget::TODAY]),
            CounsellorAppointmentsWidget::make(['list' => CounsellorAppointmentsWidget::NEEDS_RECORDING]),
            CounsellorAppointmentsWidget::make(['list' => CounsellorAppointmentsWidget::UPCOMING]),
        ];
    }
}
