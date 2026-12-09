<?php

declare(strict_types=1);

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/**
 * Edits a completed session's record (note and next step) and attaches files to it. Only the counsellor who held
 * the session, managers and admins may do so. Files go to the private disk; the audit log records that the record
 * changed and which files were added, never the note itself.
 */
final readonly class RecordSessionDetails
{
    /**
     * @param  array<string, string>  $files  uploaded paths on the local disk, keyed by path, valued by original file name
     */
    public function update(Schedule $appointment, User $by, ?string $sessionNote, ?string $nextStep, array $files = []): void
    {
        $this->authorize($appointment, $by);

        if ($appointment->getAppointmentStatus() !== AppointmentStatus::COMPLETED) {
            throw ValidationException::withMessages(['session_note' => 'Only a completed session has a record to edit.']);
        }

        $appointment->metadata = array_merge($appointment->metadata ?? [], [
            'session_note' => $sessionNote,
            'next_step' => $nextStep,
            'session_record_updated_at' => now()->toIso8601String(),
            'session_record_updated_by' => $by->getKey(),
        ]);
        $appointment->save();

        $this->log($appointment, $by, 'Session record updated');

        $this->attachFiles($appointment, $by, $files);
    }

    /**
     * Move uploaded files into the session's private attachments.
     *
     * @param  array<string, string>  $files  uploaded paths on the local disk, keyed by path, valued by original file name
     */
    public function attachFiles(Schedule $appointment, User $by, array $files): void
    {
        if ($files === []) {
            return;
        }

        $this->authorize($appointment, $by);

        $disk = Storage::disk('local');
        $added = [];

        foreach ($files as $path => $originalName) {
            if (! $disk->exists($path)) {
                continue;
            }

            $media = $appointment->addMediaFromDisk($path, 'local')
                ->usingName(pathinfo($originalName, PATHINFO_FILENAME))
                ->usingFileName($originalName)
                ->withCustomProperties(['uploaded_by' => $by->getKey()])
                ->toMediaCollection(Schedule::SESSION_ATTACHMENTS);

            $disk->delete($path);
            $added[] = $media->file_name;
        }

        if ($added !== []) {
            $this->log($appointment, $by, 'Session files attached', ['files' => $added]);
        }
    }

    private function authorize(Schedule $appointment, User $by): void
    {
        if (! $appointment->sessionNotesVisibleTo($by)) {
            throw new AuthorizationException('Only the counsellor who held this session, managers and admins can change its record.');
        }
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function log(Schedule $appointment, User $by, string $description, array $properties = []): void
    {
        activity()
            ->performedOn($appointment)
            ->causedBy($by)
            ->withProperties($properties)
            ->tap(fn (Activity $activity) => $activity->setAttribute('team_id', $appointment->team_id))
            ->log($description);
    }
}
