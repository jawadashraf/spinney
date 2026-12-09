<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\CallPlan;
use App\Models\Company;
use App\Models\People;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What reception may know about a caller and where to send them.
 *
 * Reception sees only who is calling (name and whether they are a service user, another contact or a company), the
 * service user's liaison, and each liaison's extension. Nothing else from a record is exposed through here.
 */
final class ReceptionDirectory
{
    /**
     * The record a number belongs to, service users first.
     */
    public static function identify(Team $team, ?string $phone): People|Company|null
    {
        $normalized = PhoneNumber::normalize($phone);

        if ($normalized === null) {
            return null;
        }

        return PhoneContacts::forNumber($team, $normalized)->first();
    }

    /**
     * The liaison on the service user's active call plan, when they can still be given calls.
     */
    public static function liaisonFor(People $serviceUser): ?User
    {
        if (! $serviceUser->is_service_user) {
            return null;
        }

        $liaisonId = CallPlan::query()
            ->where('team_id', $serviceUser->team_id)
            ->where('people_id', $serviceUser->id)
            ->where('is_active', true)
            ->whereNotNull('assigned_user_id')
            ->latest('id')
            ->value('assigned_user_id');

        return $liaisonId === null ? null : self::liaisons()->whereKey($liaisonId)->first();
    }

    /**
     * Active staff with a liaison role, in the current permissions team.
     *
     * @return Builder<User>
     */
    public static function liaisons(): Builder
    {
        return User::query()
            ->active()
            ->whereHas('roles', fn (Builder $roles): Builder => $roles->whereIn('name', ReceptionPermissions::LIAISON_ROLES));
    }

    /**
     * Liaisons for reception to choose from, labelled with their extension and whether they are on shift now.
     *
     * @return Collection<int, string>
     */
    public static function liaisonOptions(): Collection
    {
        return self::liaisons()
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (User $liaison): array => [$liaison->id => self::liaisonLabel($liaison)]);
    }

    public static function liaisonLabel(User $liaison): string
    {
        $details = array_filter([
            filled($liaison->phone_extension) ? 'ext '.$liaison->phone_extension : 'no extension set',
            $liaison->isWithinWorkHours() ? 'on shift now' : null,
        ]);

        return $liaison->name.' ('.implode(', ', $details).')';
    }

    /**
     * The liaison ring group's number, when one is configured.
     */
    public static function ringGroup(): ?string
    {
        $ringGroup = config('services.yeastar.liaison_ring_group');

        return filled($ringGroup) ? (string) $ringGroup : null;
    }

    /**
     * How reception sees a caller: a short label with no record details.
     */
    public static function describe(People|Company|null $contact): string
    {
        return match (true) {
            $contact instanceof Company => 'Company: '.$contact->name,
            $contact instanceof People && $contact->is_service_user => 'Service user: '.$contact->name,
            $contact instanceof People => 'Known contact: '.$contact->name,
            default => 'New caller (number not in Spinney)',
        };
    }
}
