<?php

declare(strict_types=1);

namespace App\Filament\Resources\Schedules\Actions;

use App\Actions\Appointments\RecordSessionDetails;
use App\Enums\AppointmentStatus;
use App\Models\Schedule;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Support\Enums\Width;

/**
 * Lets the counsellor who held a completed session (or a manager) improve its note and next step, or add files.
 */
final class EditSessionRecordAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'edit_session_record';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Edit session record')
            ->icon('heroicon-o-pencil-square')
            ->color('gray')
            ->modalHeading('Edit the session record')
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalSubmitActionLabel('Save')
            ->fillForm(fn (Schedule $record): array => [
                'session_note' => $record->metadata['session_note'] ?? null,
                'next_step' => $record->metadata['next_step'] ?? null,
            ])
            ->schema([
                SessionRecordFields::sessionNote(),
                SessionRecordFields::nextStep(),
                SessionRecordFields::attachments()->label('Add files'),
            ])
            ->visible(fn (Schedule $record): bool => $record->getAppointmentStatus() === AppointmentStatus::COMPLETED
                && $record->sessionNotesVisibleTo(self::currentUser()))
            ->action(function (Schedule $record, array $data, RecordSessionDetails $details): void {
                $details->update(
                    $record,
                    self::currentUser() ?? abort(403),
                    $data['session_note'] ?? null,
                    $data['next_step'] ?? null,
                    SessionRecordFields::uploadedFiles($data),
                );
            })
            ->successNotificationTitle('Session record saved');
    }

    private static function currentUser(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}
