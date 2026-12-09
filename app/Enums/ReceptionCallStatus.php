<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * Where a call taken by reception stands.
 */
enum ReceptionCallStatus: string implements HasColor, HasIcon, HasLabel
{
    /** Reception has saved the details and is transferring the call. */
    case Transferring = 'transferring';

    /** A liaison took the transferred call. */
    case Connected = 'connected';

    /** Nobody answered the transfer; a liaison must ring the caller back. */
    case CallBack = 'call_back';

    /** The liaison has dealt with it. */
    case Closed = 'closed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Transferring => 'Transferring',
            self::Connected => 'Liaison answered',
            self::CallBack => 'Call back needed',
            self::Closed => 'Done',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Transferring => 'info',
            self::Connected => 'success',
            self::CallBack => 'warning',
            self::Closed => 'gray',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Transferring => 'heroicon-o-arrow-right-circle',
            self::Connected => 'heroicon-o-phone',
            self::CallBack => 'heroicon-o-phone-arrow-up-right',
            self::Closed => 'heroicon-o-check-circle',
        };
    }

    public function isOpen(): bool
    {
        return $this !== self::Closed;
    }
}
