<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Call;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The staff the phone system knows about: call staff, whose calls count as liaison work, and reception, whose calls
 * are only logged. The PBX maps each extension to one of them (User Association).
 */
final class PhoneSystemUsers
{
    /** Roles whose extensions the PBX may map to a Spinney user. */
    public const array ROLES = [...Call::ASSIGNABLE_ROLES, ReceptionPermissions::ROLE];

    /**
     * Everyone the PBX may map, including deactivated staff, so their earlier calls still resolve.
     *
     * @return Builder<User>
     */
    public static function query(): Builder
    {
        return User::query()->whereHas('roles', fn (Builder $roles): Builder => $roles->whereIn('name', self::ROLES));
    }

    /**
     * Staff an extension can be mapped to now: deactivated users are left out.
     *
     * @return Builder<User>
     */
    public static function mappable(): Builder
    {
        return self::query()->whereNull('users.deactivated_at');
    }

    /**
     * Whether the user's calls count as liaison work: attempts on service users' calls and the notes prompt.
     */
    public static function takesLiaisonCalls(User $user): bool
    {
        return $user->hasAnyRole(Call::ASSIGNABLE_ROLES);
    }
}
