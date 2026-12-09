<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Role;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Provisions the reception role and the permissions behind the Reception page and the Reception calls list.
 *
 * Reception is deliberately narrow: a receptionist answers calls, takes the caller's basic details and transfers
 * the call to a liaison. The role is given TakeCalls:Reception and nothing else, so every other page and resource
 * stays closed to it. Liaisons see the calls passed to them; managers and admins see every reception call and can
 * cover the Reception page themselves.
 */
final class ReceptionPermissions
{
    public const string ROLE = 'reception';

    public const string TAKE_CALLS = 'TakeCalls:Reception';

    public const string VIEW_RECEPTION_CALLS = 'ViewAny:ReceptionCall';

    /** Roles that can be sent a call from reception. */
    public const array LIAISON_ROLES = ['liaison', 'volunteer_liaison'];

    /** @var list<string> */
    public const array ALL = [self::TAKE_CALLS, self::VIEW_RECEPTION_CALLS];

    /**
     * @return list<string>
     */
    public static function forRole(string $roleName): array
    {
        return match ($roleName) {
            'admin', 'manager' => self::ALL,
            'liaison', 'volunteer_liaison' => [self::VIEW_RECEPTION_CALLS],
            self::ROLE => [self::TAKE_CALLS],
            default => [],
        };
    }

    /**
     * Create the permissions, add a reception role to every team that has staff roles, and grant the permissions
     * to matching roles (optionally for one team only). Safe to run repeatedly.
     */
    public static function ensure(?int $teamId = null): void
    {
        foreach (self::ALL as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        Role::query()
            ->where('name', 'liaison')
            ->whereNotNull('team_id')
            ->when($teamId !== null, fn ($query) => $query->where('team_id', $teamId))
            ->pluck('team_id')
            ->unique()
            ->each(fn (int $team): Role => Role::firstOrCreate(['name' => self::ROLE, 'team_id' => $team], ['guard_name' => 'web']));

        Role::query()
            ->where('name', '!=', 'super_admin')
            ->when($teamId !== null, fn ($query) => $query->where('team_id', $teamId))
            ->each(function (Role $role): void {
                $granted = self::forRole($role->name);
                $revoked = array_values(array_diff(
                    array_intersect(self::ALL, $role->permissions->pluck('name')->all()),
                    $granted,
                ));

                if ($granted !== []) {
                    $role->givePermissionTo($granted);
                }

                if ($revoked !== []) {
                    $role->revokePermissionTo($revoked);
                }
            });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
