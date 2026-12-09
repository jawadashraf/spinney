<?php

declare(strict_types=1);

namespace App\Actions\Reception;

use App\Enums\ReceptionCallStatus;
use App\Models\ReceptionCall;
use App\Models\User;

/**
 * Records that a liaison took a transferred call. For a call sent to any free liaison, this is how the call (and a
 * new caller's enquiry) finds its owner.
 */
final readonly class AnswerReceptionCall
{
    public function handle(ReceptionCall $call, User $liaison): ReceptionCall
    {
        $call->passTo($liaison);

        $call->update([
            'status' => ReceptionCallStatus::Connected,
            'transfer_answered_at' => $call->transfer_answered_at ?? now(),
        ]);

        return $call;
    }
}
