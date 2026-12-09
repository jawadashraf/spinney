<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CounselorType;
use App\Models\Concerns\HasProfilePhoto;
use App\Models\Pivots\DepartmentUser;
use App\Models\Pivots\TaskUser;
use App\Support\ReceptionPermissions;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Exception;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
/**
 * @property string $name
 * @property string $email
 * @property string|null $password
 * @property string|null $profile_photo_path
 * @property-read string $profile_photo_url
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $deactivated_at
 * @property string|null $remember_token
 * @property string|null $two_factor_secret
 * @property array<int, string> $counselor_types
 * @property string|null $phone_extension
 *
 * @method array getBookableSlots(string $date, int $duration)
 */
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Jetstream\HasTeams;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Activitylog\Models\Concerns\HasActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Traits\HasRoles;
use Zap\Data\FrequencyConfig;
use Zap\Models\Concerns\HasSchedules;

#[Appends([
    'name',
    'profile_photo_url',
])]
#[Fillable([
    'name',
    'first_name',
    'last_name',
    'email',
    'password',
    'is_system_admin',
    'counselor_types',
    'phone_extension',
])]
#[Hidden([
    'password',
    'remember_token',
    'two_factor_recovery_codes',
    'two_factor_secret',
])]
final class User extends Authenticatable implements FilamentUser, HasAvatar, HasTenants, MustVerifyEmail
{
    use HasActivity;
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasProfilePhoto;
    use HasRoles {
        HasRoles::teams as permissionTeams;
    }
    use HasSchedules;
    use HasTeams {
        HasTeams::teams insteadof HasRoles;
    }
    use Notifiable;
    use TwoFactorAuthenticatable;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logExcept(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])
            ->dontLogEmptyChanges();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'password' => 'hashed',
            'is_system_admin' => 'boolean',
            'counselor_types' => 'array',
        ];
    }

    public function getNameAttribute(): string
    {
        if ($this->first_name && $this->last_name) {
            return "{$this->first_name} {$this->last_name}";
        }

        return $this->attributes['name'] ?? '';
    }

    protected static function booted(): void
    {
        self::saving(function (User $user): void {
            if (isset($user->attributes['name']) && ! isset($user->attributes['first_name'])) {
                $nameParts = explode(' ', trim((string) $user->attributes['name']), 2);
                $user->first_name = $nameParts[0];
                $user->last_name = $nameParts[1] ?? $nameParts[0];
            }

            if ($user->first_name && $user->last_name) {
                $user->attributes['name'] = "{$user->first_name} {$user->last_name}";
            }

            if ($user->first_name && $user->last_name) {
                $user->attributes['name'] = "{$user->first_name} {$user->last_name}";
            }
        });
    }

    public function isVolunteerLiaison(): bool
    {
        if (class_exists(Filament::class)) {
            $team = Filament::getTenant() ?? $this->currentTeam ?? $this->teams()->first() ?? auth()->user()->currentTeam ?? Team::first();
            if ($team) {
                setPermissionsTeamId($team->getKey());
            }
        }

        return $this->hasRole('volunteer_liaison');
    }

    public function isRestrictedVolunteerLiaison(): bool
    {
        return $this->isVolunteerLiaison()
            && $this->roles->where('name', '!=', 'volunteer_liaison')->isEmpty();
    }

    /**
     * Receptionists with no other role: they only take calls and pass them to a liaison.
     */
    public function isReceptionOnly(): bool
    {
        return $this->hasRole(ReceptionPermissions::ROLE)
            && $this->roles->where('name', '!=', ReceptionPermissions::ROLE)->isEmpty();
    }

    public function isWithinWorkHours(?CarbonInterface $at = null): bool
    {
        $at = $at instanceof CarbonInterface ? Carbon::parse($at->format('Y-m-d H:i:s'), 'Europe/London') : Carbon::now('Europe/London');
        $dateStr = $at->format('Y-m-d');
        $timeStr = $at->format('H:i');

        $availabilitySchedules = $this->schedules()
            ->active()
            ->availability()
            ->forDate($dateStr)
            ->with('periods')
            ->get();

        foreach ($availabilitySchedules as $schedule) {
            if (! ($schedule->metadata['is_approved'] ?? false)) {
                continue;
            }

            if (! $schedule->isActiveOn($dateStr)) {
                continue;
            }

            if ($schedule->is_recurring) {
                $config = $schedule->frequency_config;
                if ($config instanceof FrequencyConfig && ! $config->shouldCreateRecurringInstance($schedule, $at)) {
                    continue;
                }
            }

            foreach ($schedule->periods as $period) {
                if (! $period->start_time) {
                    continue;
                }
                if (! $period->end_time) {
                    continue;
                }
                $startTime = substr((string) $period->start_time, 0, 5);
                $endTime = substr((string) $period->end_time, 0, 5);

                if ($timeStr >= $startTime && $timeStr <= $endTime) {
                    return true;
                }
            }
        }

        return false;
    }

    public function getWeeklyScheduledMinutes(string $startDate, string $endDate): int
    {
        return $this->getTotalScheduledTime($startDate, $endDate);
    }

    public function hasSpecialty(CounselorType $type): bool
    {
        /** @var array<int, string> $types */
        $types = $this->counselor_types ?? [];

        return in_array($type->value, $types);
    }

    public function addSpecialty(CounselorType $type): void
    {
        /** @var array<int, string> $types */
        $types = $this->counselor_types ?? [];
        if (! in_array($type->value, $types)) {
            $types[] = $type->value;
            $this->forceFill(['counselor_types' => $types]);
            $this->save();
        }
    }

    public function removeSpecialty(CounselorType $type): void
    {
        /** @var array<int, string> $types */
        $types = $this->counselor_types ?? [];
        $types = array_filter($types, fn (string $t): bool => $t !== $type->value);
        $this->forceFill(['counselor_types' => array_values($types)]);
        $this->save();
    }

    /**
     * @return HasMany<UserSocialAccount, $this>
     */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(UserSocialAccount::class);
    }

    /**
     * @return BelongsToMany<Task, $this, TaskUser>
     */
    public function tasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class)
            ->using(TaskUser::class)
            ->withPivot('team_id')
            ->withTimestamps();
    }

    /**
     * @return HasMany<Call, $this>
     */
    public function assignedCalls(): HasMany
    {
        return $this->hasMany(Call::class, 'assigned_user_id');
    }

    /**
     * @return HasMany<Opportunity, $this>
     */
    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class, 'creator_id');
    }

    /**
     * @return HasOne<People, $this>
     */
    public function people(): HasOne
    {
        return $this->hasOne(People::class);
    }

    /**
     * @return BelongsToMany<Department, $this, DepartmentUser>
     */
    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class)
            ->using(DepartmentUser::class)
            ->withPivot('team_id')
            ->withTimestamps();
    }

    /**
     * Availability periods that appointments can be booked into. Overrides Zap's version so that only availability a
     * manager has approved (metadata.is_approved = true) is offered, matching the Approval Status staff see.
     *
     * @return Collection<int, object>
     */
    protected function getAvailabilityPeriodsForDate(string $date): Collection
    {
        $checkDate = Carbon::parse($date);

        $schedules = Schedule::query()
            ->where('schedulable_type', $this->getMorphClass())
            ->where('schedulable_id', $this->getKey())
            ->availability()
            ->active()
            ->forDate($date)
            ->where('metadata->is_approved', true)
            ->with('periods')
            ->get();

        $periods = collect();

        foreach ($schedules as $schedule) {
            /** @var Schedule $schedule */
            if (! $schedule->isActiveOn($date)) {
                continue;
            }

            if ($schedule->is_recurring) {
                if ($this->shouldCreateRecurringInstance($schedule, $checkDate)) {
                    foreach ($schedule->periods as $period) {
                        $periods->push((object) ['start_time' => $period->start_time, 'end_time' => $period->end_time]);
                    }
                }

                continue;
            }

            $schedule->periods()->forDate($date)->get(['start_time', 'end_time'])->each(fn ($period) => $periods->push($period));
        }

        return $periods;
    }

    /**
     * Counsellors and assessors only see the service users they have appointments with; staff with wider roles
     * (liaison, manager, admin) keep their usual access.
     */
    public function isLimitedToOwnClients(): bool
    {
        return ! $this->managesAppointments()
            && $this->hasAnyRole(['counselor', 'assessor'])
            && ! $this->hasAnyRole(['liaison', 'volunteer_liaison']);
    }

    /**
     * IDs of the service users this person has appointments with.
     *
     * @return array<int, int>
     */
    public function appointmentClientIds(): array
    {
        return Schedule::query()
            ->where('schedulable_type', $this->getMorphClass())
            ->where('schedulable_id', $this->getKey())
            ->where('schedule_type', 'appointment')
            ->pluck('metadata')
            ->map(fn (mixed $metadata): int => (int) (is_array($metadata) ? ($metadata['service_user_id'] ?? 0) : 0))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Whether this is a counsellor (not a manager) who has appointments with the given person. Such a counsellor
     * may read that client's standard notes and care plans, never anyone else's.
     */
    public function isCounsellorFor(int $personId): bool
    {
        return $this->isLimitedToOwnClients()
            && $this->hasRole('counselor')
            && in_array($personId, $this->appointmentClientIds(), true);
    }

    /**
     * Managers and admins oversee all of a service user's activity, so they read restricted (e.g. safeguarding) notes.
     */
    public function canSeeRestrictedNotes(): bool
    {
        return $this->isSuperAdmin() || $this->hasAnyRole(['admin', 'manager']);
    }

    /**
     * Managers and admins see and manage every appointment; other staff only those they are booked to hold.
     */
    public function managesAppointments(): bool
    {
        return $this->isSuperAdmin() || $this->hasAnyRole(['admin', 'manager']);
    }

    /**
     * Determine if this user is a system administrator or has super_admin role across any team.
     */
    public function isSuperAdmin(): bool
    {
        if ($this->is_system_admin) {
            return true;
        }

        return $this->hasRoleInAnyTeam('super_admin');
    }

    /**
     * Determine if this user has the given role in any team, ignoring the current permissions team context.
     */
    public function hasRoleInAnyTeam(string $roleName): bool
    {
        return DB::table(config('permission.table_names.model_has_roles', 'model_has_roles'))
            ->join(
                config('permission.table_names.roles', 'roles'),
                config('permission.table_names.model_has_roles', 'model_has_roles').'.role_id',
                '=',
                config('permission.table_names.roles', 'roles').'.id'
            )
            ->where(config('permission.table_names.model_has_roles', 'model_has_roles').'.model_type', $this->getMorphClass())
            ->where(config('permission.table_names.model_has_roles', 'model_has_roles').'.model_id', $this->getKey())
            ->where(config('permission.table_names.roles', 'roles').'.name', $roleName)
            ->exists();
    }

    /**
     * Determine if this user can impersonate other users.
     */
    public function canImpersonate(): bool
    {
        return $this->isSuperAdmin()
            || $this->can('Impersonate:User');
    }

    /**
     * Determine if this user can be impersonated.
     */
    public function canBeImpersonated(): bool
    {
        return ! $this->isSuperAdmin() && ! $this->isDeactivated();
    }

    /**
     * Whether this user may deactivate or reactivate the given staff member's account. Nobody can lock themselves
     * or a super admin out, and only admins can lock out another admin.
     */
    public function canChangeAccountStatusOf(User $staff): bool
    {
        if ($staff->is($this) || $staff->isSuperAdmin() || ! $this->can('Update:User')) {
            return false;
        }

        return ! $staff->hasRoleInAnyTeam('admin') || $this->isSuperAdmin() || $this->hasRoleInAnyTeam('admin');
    }

    /**
     * A deactivated account cannot sign in to any panel; its history stays attached to it.
     */
    public function isDeactivated(): bool
    {
        return $this->deactivated_at !== null;
    }

    /**
     * Staff whose accounts have not been deactivated.
     *
     * @param  Builder<User>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('deactivated_at'));
    }

    /**
     * @throws Exception
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if ($this->isDeactivated()) {
            return false;
        }

        if ($panel->getId() === 'sysadmin') {
            return $this->is_system_admin && $this->hasVerifiedEmail();
        }

        if ($panel->getId() === 'app' || $panel->getId() === 'knowledge-base') {
            if ($this->hasVerifiedEmail()) {
                return true;
            }

            return $this->hasRoleInAnyTeam('service_user');
        }

        return false;
    }

    /**
     * @return array<Model>|Collection<Model>
     */
    /**
     * @return Collection<int, Team>
     */
    public function getTenants(Panel $panel): Collection
    {
        if ($this->is_system_admin) {
            return Team::all();
        }

        return $this->allTeams();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        if ($this->is_system_admin) {
            return true;
        }

        return $this->allTeams()->pluck('id')->contains($tenant->getKey());
    }

    /**
     * @return BelongsToMany<Team, $this>
     */
    public function team(): BelongsToMany
    {
        return $this->teams();
    }

    /**
     * @return BelongsToMany<Team, $this>
     */
    public function organization(): BelongsToMany
    {
        return $this->teams();
    }
}
