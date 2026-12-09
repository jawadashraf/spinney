<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Who reception passes a call to.
 */
enum ReceptionRouting: string implements HasLabel
{
    /** The liaison on the service user's active call plan. */
    case OwnLiaison = 'own_liaison';

    /** A liaison the receptionist picks. */
    case SpecificLiaison = 'specific_liaison';

    /** The liaison ring group: whoever answers first takes the call. */
    case AnyLiaison = 'any_liaison';

    public function getLabel(): string
    {
        return match ($this) {
            self::OwnLiaison => 'Their liaison',
            self::SpecificLiaison => 'A specific liaison',
            self::AnyLiaison => 'Any free liaison',
        };
    }
}
