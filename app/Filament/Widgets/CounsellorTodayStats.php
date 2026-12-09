<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\AttendanceStatus;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Models\Schedule;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

/**
 * The top of the Counsellor Dashboard: the counsellor's own sessions today, this week, still to record, and how
 * the last 30 days went. Uses the Appointments access rules, so each counsellor counts only their own.
 */
final class CounsellorTodayStats extends StatsOverviewWidget
{
    public const int RECENT_DAYS = 30;

    protected static bool $isDiscovered = false;

    protected ?string $heading = 'My sessions';

    /**
     * @return array<int, Stat>
     */
    protected function getStats(): array
    {
        $today = now()->toDateString();
        $open = fn (): Builder => Schedule::whereAppointmentStatus(AppointmentResource::getEloquentQuery(), Schedule::OPEN_STATUSES);
        $recent = fn (): Builder => AppointmentResource::getEloquentQuery()
            ->whereDate('start_date', '>=', now()->subDays(self::RECENT_DAYS)->toDateString());

        $todayCount = $open()->whereDate('start_date', $today)->count();
        $weekCount = $open()->whereDate('start_date', '>', $today)->whereDate('start_date', '<=', now()->addDays(7)->toDateString())->count();
        $needsRecording = $open()->whereDate('start_date', '<', $today)->count();
        $attended = $recent()->where('metadata->attendance', AttendanceStatus::ATTENDED->value)->count();
        $noShows = $recent()->where('metadata->attendance', AttendanceStatus::NO_SHOW->value)->count();

        return [
            Stat::make('Sessions today', (string) $todayCount)
                ->descriptionIcon('heroicon-o-calendar')
                ->color($todayCount > 0 ? 'info' : 'gray')
                ->url(fn (): string => AppointmentResource::getUrl('index', ['activeTab' => 'upcoming'])),
            Stat::make('Next 7 days', (string) $weekCount)
                ->description('Booked after today')
                ->descriptionIcon('heroicon-o-calendar-days')
                ->color('gray')
                ->url(fn (): string => AppointmentResource::getUrl('index', ['activeTab' => 'upcoming'])),
            Stat::make('Still to record', (string) $needsRecording)
                ->description($needsRecording > 0 ? 'Past sessions with no outcome' : 'All recorded')
                ->descriptionIcon('heroicon-o-pencil-square')
                ->color($needsRecording > 0 ? 'warning' : 'success')
                ->url(fn (): string => AppointmentResource::getUrl('index', ['activeTab' => 'needs_recording'])),
            Stat::make('Held (last '.self::RECENT_DAYS.' days)', (string) $attended)
                ->description("{$noShows} no-show".($noShows === 1 ? '' : 's'))
                ->descriptionIcon('heroicon-o-check-circle')
                ->color('success')
                ->url(fn (): string => AppointmentResource::getUrl('index', ['activeTab' => 'completed'])),
        ];
    }

    public static function canView(): bool
    {
        return AppointmentResource::canAccess();
    }
}
