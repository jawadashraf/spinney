<?php

declare(strict_types=1);

namespace App\Actions\Reception;

use App\Enums\ReceptionCallStatus;
use App\Models\ReceptionCall;
use App\Models\User;
use App\Notifications\ReceptionCallNotification;
use Illuminate\Validation\ValidationException;

/**
 * Nobody picked up the transfer, so reception took the caller back: a liaison must ring them. A call sent to any
 * free liaison needs a liaison chosen here.
 */
final readonly class RequestReceptionCallBack
{
    /**
     * @throws ValidationException
     */
    public function handle(ReceptionCall $call, ?User $liaison = null): ReceptionCall
    {
        if ($liaison !== null) {
            $call->passTo($liaison);
        }

        $assignee = $call->assignedUser()->first()
            ?? throw ValidationException::withMessages(['assigned_user_id' => 'Choose the liaison who should ring the caller back.']);

        $call->update(['status' => ReceptionCallStatus::CallBack]);

        $assignee->notify(new ReceptionCallNotification($call, ReceptionCallNotification::CALL_BACK));

        return $call;
    }
}
