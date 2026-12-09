<?php

declare(strict_types=1);

namespace App\Actions\Reception;

use App\Enums\ReceptionCallStatus;
use App\Models\ReceptionCall;
use App\Models\User;

/**
 * The liaison has dealt with the call. A call nobody had taken yet becomes theirs.
 */
final readonly class CloseReceptionCall
{
    public function handle(ReceptionCall $call, User $liaison): ReceptionCall
    {
        if ($call->assigned_user_id === null) {
            $call->passTo($liaison);
        }

        $call->update([
            'status' => ReceptionCallStatus::Closed,
            'closed_at' => now(),
        ]);

        return $call;
    }
}
