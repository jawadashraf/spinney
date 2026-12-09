<?php

declare(strict_types=1);

namespace App\Livewire\App\Reception;

use App\Enums\ReceptionCallStatus;
use App\Enums\ReceptionRouting;
use App\Filament\Resources\ReceptionCalls\ReceptionCallResource;
use App\Models\ReceptionCall;
use App\Models\User;
use App\Support\ReceptionPermissions;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Sits on every panel page for liaisons and pops up a notice as soon as reception saves a call for them, so they
 * know who is on the line before the transfer rings. Shared hosting has no websockets, so this polls.
 */
final class IncomingReceptionCallPrompt extends Component
{
    /** How often an open, visible tab checks for a transfer. */
    public const int POLL_SECONDS = 10;

    /** Transfers older than this are left to the Reception calls list. */
    public const int RECENT_MINUTES = 10;

    #[Locked]
    public ?int $teamId = null;

    public static function shouldRender(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && Filament::getTenant() !== null
            && $user->hasAnyRole(ReceptionPermissions::LIAISON_ROLES);
    }

    public function mount(): void
    {
        $this->teamId = Filament::getTenant()?->getKey();
    }

    public function checkForTransfers(): void
    {
        $user = auth()->user();

        if (! $user instanceof User || $this->teamId === null) {
            return;
        }

        $calls = ReceptionCall::query()
            ->with(['person', 'company'])
            ->where('team_id', $this->teamId)
            ->where('status', ReceptionCallStatus::Transferring)
            ->where('created_at', '>=', now()->subMinutes(self::RECENT_MINUTES))
            ->where(fn (Builder $calls): Builder => $calls
                ->where('assigned_user_id', $user->id)
                ->orWhere(fn (Builder $unassigned): Builder => $unassigned
                    ->whereNull('assigned_user_id')
                    ->where('routing', ReceptionRouting::AnyLiaison)))
            ->oldest()
            ->get();

        foreach ($calls as $call) {
            // Offer each transfer once per liaison, in whichever tab notices it first.
            if (! Cache::add("reception-call-prompted:{$call->id}:{$user->id}", true, now()->addHour())) {
                continue;
            }

            $notification = Notification::make()
                ->title(($call->is_urgent ? 'URGENT: ' : '').'Reception is transferring '.$call->callerLabel())
                ->body(($call->isFromServiceUser() ? 'Service user. ' : '').$call->category->getLabel().': '.$call->reason)
                ->icon('heroicon-o-phone-arrow-down-left')
                ->persistent()
                ->actions([
                    Action::make('open')
                        ->label('Open reception calls')
                        ->url(ReceptionCallResource::getUrl('index')),
                ]);

            ($call->is_urgent ? $notification->danger() : $notification->info())->send();
        }
    }

    public function render(): View
    {
        return view('livewire.app.reception.incoming-reception-call-prompt');
    }
}
