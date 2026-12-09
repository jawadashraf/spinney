<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\AppointmentStatus;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Filament\Resources\Schedules\Actions\CompleteAppointmentAction;
use App\Models\Schedule;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * One of the counsellor's own appointment lists, chosen with make(['list' => ...]): today's sessions, past sessions
 * whose outcome still needs recording, or the next two weeks. Uses the Appointments access rules, so a counsellor
 * only ever sees their own appointments.
 */
final class CounsellorAppointmentsWidget extends TableWidget
{
    public const string TODAY = 'today';

    public const string NEEDS_RECORDING = 'needs_recording';

    public const string UPCOMING = 'upcoming';

    public const int UPCOMING_DAYS = 14;

    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = 'full';

    public string $list = self::TODAY;

    public static function canView(): bool
    {
        return AppointmentResource::canAccess();
    }

    protected function getTableHeading(): string
    {
        return match ($this->list) {
            self::NEEDS_RECORDING => 'Sessions still to record',
            self::UPCOMING => 'Coming up (next '.self::UPCOMING_DAYS.' days)',
            default => "Today's sessions",
        };
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->appointments())
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->emptyStateHeading(match ($this->list) {
                self::NEEDS_RECORDING => 'Every past session has been recorded',
                self::UPCOMING => 'Nothing booked in the next '.self::UPCOMING_DAYS.' days',
                default => 'No sessions today',
            })
            ->columns([
                TextColumn::make('start_date')
                    ->label('Date')
                    ->date('D d M')
                    ->visible($this->list !== self::TODAY),
                TextColumn::make('time')
                    ->label('Time')
                    ->state(fn (Schedule $record): string => $record->timeRange()),
                TextColumn::make('attendee')
                    ->label('Client')
                    ->state(fn (Schedule $record): string => $record->attendeeName())
                    ->weight('medium'),
                TextColumn::make('appointment_type')
                    ->label('Type')
                    ->state(fn (Schedule $record): ?string => $record->getCounselorType()?->getLabel())
                    ->placeholder('—'),
                TextColumn::make('appointment_status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (Schedule $record): string => $record->getAppointmentStatus()->getLabel())
                    ->color(fn (Schedule $record): string => $record->getAppointmentStatus()->getColor()),
            ])
            ->recordUrl(fn (Schedule $record): string => AppointmentResource::getUrl('view', ['record' => $record]))
            ->recordActions([
                Action::make('open')
                    ->label('Open')
                    ->icon('heroicon-o-arrow-right')
                    ->color('gray')
                    ->url(fn (Schedule $record): string => AppointmentResource::getUrl('view', ['record' => $record])),
                CompleteAppointmentAction::make('complete_appointment')
                    ->label('Record session')
                    ->visible(fn (Schedule $record): bool => $this->list !== self::UPCOMING
                        && $record->getAppointmentStatus()->canTransitionTo(AppointmentStatus::COMPLETED)
                        && $record->sessionNotesVisibleTo(auth()->user() instanceof User ? auth()->user() : null)),
            ])
            ->headerActions([
                Action::make('view_all')
                    ->label('All my appointments')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->url(fn (): string => AppointmentResource::getUrl('index', ['activeTab' => $this->list === self::NEEDS_RECORDING ? 'needs_recording' : 'upcoming'])),
            ]);
    }

    /**
     * @return Builder<Schedule>
     */
    private function appointments(): Builder
    {
        $today = now()->toDateString();
        $open = Schedule::whereAppointmentStatus(AppointmentResource::getEloquentQuery(), Schedule::OPEN_STATUSES);

        return match ($this->list) {
            self::NEEDS_RECORDING => $open->whereDate('start_date', '<', $today)->orderByDesc('start_date'),
            self::UPCOMING => $open
                ->whereDate('start_date', '>', $today)
                ->whereDate('start_date', '<=', now()->addDays(self::UPCOMING_DAYS)->toDateString())
                ->orderBy('start_date'),
            default => $open->whereDate('start_date', $today)->orderBy('metadata->start_time'),
        };
    }
}
