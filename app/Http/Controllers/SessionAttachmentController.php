<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Schedule;
use App\Models\User;
use Illuminate\Http\Request;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads a file attached to a session record. The files sit on the private disk, so this is the only way to
 * reach them: the counsellor who held the session, managers and admins in the same team.
 */
final class SessionAttachmentController
{
    public function __invoke(Request $request, Media $media): StreamedResponse
    {
        $appointment = $media->model;
        $user = $request->user();

        abort_unless(
            $media->collection_name === Schedule::SESSION_ATTACHMENTS
                && $appointment instanceof Schedule
                && $user instanceof User
                && $user->belongsToTeam($appointment->team)
                && $appointment->sessionNotesVisibleTo($user),
            404,
        );

        return $media->toResponse($request);
    }
}
