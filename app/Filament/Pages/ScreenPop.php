<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Models\Team;
use App\Models\User;
use App\Support\PhoneContacts;
use App\Support\ScreenPopDestination;
use Filament\Facades\Filament;
use Filament\Pages\Page;

/**
 * Where the phone system's screen pop lands. The PBX keeps one URL per contact and shows it to whoever answers,
 * so the choice is made here, where Spinney knows who is signed in: reception gets the Reception page with the
 * caller filled in; everyone else gets the contact's call or record. Nothing is shown on this page itself.
 */
final class ScreenPop extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'screen-pop';

    protected string $view = 'filament.pages.screen-pop';

    /**
     * Every destination does its own authorization, so any signed-in member of the team may arrive here.
     */
    public static function canAccess(): bool
    {
        return auth()->check();
    }

    public function mount(): void
    {
        /** @var Team $team */
        $team = Filament::getTenant();

        /** @var User $user */
        $user = auth()->user();

        $contactKey = request()->query('contact');
        $contact = PhoneContacts::find($team, is_string($contactKey) ? $contactKey : null);

        if ($user->isReceptionOnly()) {
            $this->redirect(Reception::getUrl($contact !== null ? ['contact' => PhoneContacts::key($contact)] : []));

            return;
        }

        $this->redirect($contact !== null ? ScreenPopDestination::for($contact, $team) : (Filament::getUrl($team) ?? '/'));
    }
}
