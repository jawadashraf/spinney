<?php

declare(strict_types=1);

namespace App\Filament\Resources\Appointments\Pages;

use App\Filament\Concerns\SyncsPermissionTeamId;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Filament\Resources\Schedules\Actions\CancelAppointmentAction;
use App\Filament\Resources\Schedules\Actions\CompleteAppointmentAction;
use App\Filament\Resources\Schedules\Actions\ConfirmAppointmentAction;
use App\Filament\Resources\Schedules\Actions\EditSessionRecordAction;
use App\Filament\Resources\ServiceUsers\ServiceUserResource;
use App\Models\Schedule;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

final class ViewAppointment extends ViewRecord
{
    use SyncsPermissionTeamId;

    protected static string $resource = AppointmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open_client_record')
                ->label('Open client record')
                ->icon('heroicon-o-user')
                ->color('gray')
                ->url(fn (Schedule $record): string => ServiceUserResource::getUrl('view', ['record' => $record->metadata['service_user_id']]))
                ->visible(fn (Schedule $record): bool => $record->isServiceUserAppointment()
                    && filled($record->metadata['service_user_id'] ?? null)
                    && $record->sessionNotesVisibleTo(auth()->user() instanceof User ? auth()->user() : null)),
            ConfirmAppointmentAction::make('confirm_appointment'),
            CompleteAppointmentAction::make('complete_appointment'),
            EditSessionRecordAction::make(),
            CancelAppointmentAction::make('cancel_appointment'),
            EditAction::make(),
            DeleteAction::make(),
        ];
    }
}
