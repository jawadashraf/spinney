<?php

declare(strict_types=1);

namespace App\Support;

use App\Filament\Pages\ScreenPop;
use App\Filament\Resources\Calls\CallResource;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\PeopleResource;
use App\Filament\Resources\ServiceUsers\ServiceUserResource;
use App\Models\Call;
use App\Models\Company;
use App\Models\People;
use App\Models\Team;

/**
 * Where a call with a contact opens for the staff who handle it: a service user's call due today, otherwise their
 * record, the person's record, or the company's record. Reception is sent to the Reception page instead, by
 * {@see ScreenPop}.
 */
final class ScreenPopDestination
{
    public static function for(People|Company $contact, Team $team): string
    {
        if ($contact instanceof Company) {
            return CompanyResource::getUrl('view', ['record' => $contact], panel: 'app', tenant: $team);
        }

        if (! $contact->is_service_user) {
            return PeopleResource::getUrl('view', ['record' => $contact], panel: 'app', tenant: $team);
        }

        if (! $contact->relationLoaded('calls')) {
            PhoneContacts::loadDueCalls($contact);
        }

        $dueCall = $contact->calls->first();

        if ($dueCall instanceof Call) {
            return CallResource::getUrl('view', ['record' => $dueCall], panel: 'app', tenant: $team);
        }

        return ServiceUserResource::getUrl('view', ['record' => $contact], panel: 'app', tenant: $team);
    }
}
