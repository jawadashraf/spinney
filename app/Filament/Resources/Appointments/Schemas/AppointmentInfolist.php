<?php

declare(strict_types=1);

namespace App\Filament\Resources\Appointments\Schemas;

use App\Enums\AttendeeType;
use App\Enums\CounselorType;
use App\Enums\PaymentType;
use App\Enums\SessionType;
use App\Models\Schedule;
use App\Models\User;
use App\Support\AppointmentClientSummary;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

final class AppointmentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Appointment Details')
                    ->schema([
                        TextEntry::make('name')
                            ->placeholder('—'),
                        TextEntry::make('schedulable.name')
                            ->label('Counsellor'),
                        TextEntry::make('start_date')
                            ->label('Booking Date')
                            ->date(),
                        TextEntry::make('selected_slot')
                            ->label('Time Slot')
                            ->state(fn (Schedule $record): string => $record->timeRange()),
                        TextEntry::make('description')
                            ->placeholder('—')
                            ->columnSpanFull(),
                        IconEntry::make('is_active')
                            ->boolean()
                            ->label('Active'),
                    ])
                    ->columns(2),

                Section::make('Status')
                    ->schema([
                        TextEntry::make('appointment_status')
                            ->label('Status')
                            ->badge()
                            ->state(fn (Schedule $record): string => $record->getAppointmentStatus()->getLabel())
                            ->color(fn (Schedule $record): string => $record->getAppointmentStatus()->getColor()),
                        TextEntry::make('attendance')
                            ->badge()
                            ->state(fn (Schedule $record): ?string => $record->getAttendance()?->getLabel())
                            ->color(fn (Schedule $record): string => $record->getAttendance()?->getColor() ?? 'gray')
                            ->placeholder('Not recorded yet'),
                        TextEntry::make('metadata.completed_at')
                            ->label('Recorded')
                            ->dateTime()
                            ->placeholder('—'),
                        TextEntry::make('metadata.cancellation_reason')
                            ->label('Cancellation reason')
                            ->placeholder('—')
                            ->visible(fn (Schedule $record): bool => filled($record->metadata['cancelled_at'] ?? null))
                            ->columnSpanFull(),
                    ])
                    ->columns(3),

                Section::make('About the client')
                    ->description('Health and assessment, care plans, your earlier sessions and the latest case notes.')
                    ->icon('heroicon-o-user')
                    ->collapsible()
                    ->schema([
                        ViewEntry::make('client_summary')
                            ->hiddenLabel()
                            ->view('filament.appointments.client-summary')
                            ->state(fn (Schedule $record): ?array => AppointmentClientSummary::for($record)),
                    ])
                    ->visible(fn (Schedule $record): bool => $record->isServiceUserAppointment()
                        && filled($record->metadata['service_user_id'] ?? null)
                        && $record->sessionNotesVisibleTo(self::currentUser())),

                Section::make('Session record')
                    ->description('Visible to the counsellor, managers and admins only.')
                    ->icon('heroicon-o-lock-closed')
                    ->schema([
                        TextEntry::make('metadata.session_note')
                            ->label('Session note')
                            ->formatStateUsing(fn (?string $state): string => self::sessionNoteHtml($state))
                            ->html()
                            ->prose()
                            ->placeholder('—')
                            ->columnSpanFull(),
                        TextEntry::make('metadata.next_step')
                            ->label('Next step')
                            ->placeholder('—')
                            ->columnSpanFull(),
                        ViewEntry::make('session_attachments')
                            ->label('Files')
                            ->view('filament.appointments.session-attachments')
                            ->state(fn (Schedule $record) => $record->getMedia(Schedule::SESSION_ATTACHMENTS))
                            ->columnSpanFull(),
                    ])
                    ->visible(fn (Schedule $record): bool => $record->getAttendance() !== null
                        && $record->sessionNotesVisibleTo(self::currentUser())),

                Section::make('Attendee & Billing Info')
                    ->schema([
                        TextEntry::make('metadata.attendee_type')
                            ->label('Attendee Type')
                            ->formatStateUsing(fn (?string $state): string => AttendeeType::tryFrom($state ?? '')?->getLabel() ?? '—')
                            ->badge(),
                        TextEntry::make('service_user_name')
                            ->label('Service User')
                            ->state(fn (Schedule $record): ?string => $record->serviceUserRecord()?->name)
                            ->visible(fn (Schedule $record): bool => $record->isServiceUserAppointment()),
                        TextEntry::make('metadata.external_attendee_name')
                            ->label('External Attendee Name')
                            ->visible(fn (Schedule $record): bool => ($record->metadata['attendee_type'] ?? null) === AttendeeType::EXTERNAL->value),
                        TextEntry::make('metadata.external_attendee_email')
                            ->label('External Attendee Email')
                            ->visible(fn (Schedule $record): bool => ($record->metadata['attendee_type'] ?? null) === AttendeeType::EXTERNAL->value),
                        TextEntry::make('metadata.counselor_type')
                            ->label('Appointment Type')
                            ->formatStateUsing(fn (?string $state): string => CounselorType::tryFrom($state ?? '')?->getLabel() ?? '—')
                            ->badge(),
                        TextEntry::make('metadata.session_type')
                            ->label('Session Type')
                            ->formatStateUsing(fn (?string $state): string => SessionType::tryFrom($state ?? '')?->getLabel() ?? '—')
                            ->badge(),
                        TextEntry::make('metadata.payment_type')
                            ->label('Payment')
                            ->formatStateUsing(fn (?string $state): string => PaymentType::tryFrom($state ?? '')?->getLabel() ?? '—')
                            ->badge(),
                        TextEntry::make('metadata.care_plan_id')
                            ->label('Care Plan ID')
                            ->placeholder('—'),
                    ])
                    ->columns(2),

                Section::make('System Metadata')
                    ->schema([
                        TextEntry::make('created_at')
                            ->dateTime()
                            ->label('Created'),
                        TextEntry::make('updated_at')
                            ->dateTime()
                            ->label('Updated'),
                    ])
                    ->columns(2)
                    ->collapsible()
                    ->collapsed(),
            ]);
    }

    /**
     * Session notes were plain text before the rich editor; keep their line breaks when showing them.
     */
    private static function sessionNoteHtml(?string $note): string
    {
        $note = (string) $note;

        return $note === strip_tags($note) ? nl2br(e($note)) : $note;
    }

    private static function currentUser(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}
