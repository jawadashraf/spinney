<?php

declare(strict_types=1);

namespace App\Http\Resources\Yeastar;

use App\Filament\Pages\ScreenPop;
use App\Http\Middleware\AuthenticateYeastar;
use App\Models\Company;
use App\Models\People;
use App\Models\Team;
use App\Support\PhoneContacts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A person or company as the PBX sees a contact. Only what the screen pop needs is shared, because
 * the PBX copies matched contacts into its own contact list.
 *
 * The URL is the same for whoever answers, so it opens {@see ScreenPop}, which sends reception to the Reception
 * page and everyone else to the contact's call or record.
 *
 * @property People|Company $resource
 */
final class ContactResource extends JsonResource
{
    /**
     * @return array{id: string, first_name: string|null, last_name: string|null, phone: string|null, url: string}
     */
    public function toArray(Request $request): array
    {
        /** @var Team $team */
        $team = $request->attributes->get(AuthenticateYeastar::TEAM_ATTRIBUTE);
        $contact = $this->resource;

        return [
            'id' => PhoneContacts::key($contact),
            'first_name' => $contact instanceof Company ? $contact->name : $contact->first_name,
            'last_name' => $contact instanceof Company ? null : $contact->last_name,
            'phone' => $contact->phone_normalized,
            'url' => ScreenPop::getUrl(['contact' => PhoneContacts::key($contact)], panel: 'app', tenant: $team),
        ];
    }
}
