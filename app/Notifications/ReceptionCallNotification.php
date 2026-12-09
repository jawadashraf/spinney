<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Filament\Resources\ReceptionCalls\ReceptionCallResource;
use App\Models\ReceptionCall;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Notification;

/**
 * Tells a liaison that reception is transferring a call to them, or that a caller needs ringing back.
 *
 * Sent straight away rather than queued: the queue only runs once a minute on shared hosting, and the
 * transfer reaches the liaison's phone within seconds.
 */
final class ReceptionCallNotification extends Notification
{
    public const string TRANSFER = 'transfer';

    public const string CALL_BACK = 'call_back';

    public function __construct(
        public ReceptionCall $receptionCall,
        public string $kind = self::TRANSFER,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $call = $this->receptionCall;

        $title = ($call->is_urgent ? 'URGENT: ' : '').($this->kind === self::CALL_BACK
            ? 'Call back needed: '.$call->callerLabel()
            : 'Reception is transferring '.$call->callerLabel());

        $notification = FilamentNotification::make()
            ->title($title)
            ->body($call->category->getLabel().': '.str($call->reason)->limit(140))
            ->icon('heroicon-o-phone-arrow-down-left')
            ->actions([
                Action::make('view')
                    ->label('Open reception calls')
                    ->url(ReceptionCallResource::getUrl('index', tenant: $call->team))
                    ->markAsRead(),
            ]);

        return ($call->is_urgent ? $notification->danger() : $notification->info())->getDatabaseMessage();
    }
}
