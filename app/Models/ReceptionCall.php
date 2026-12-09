<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EnquiryCategory;
use App\Enums\ReceptionCallStatus;
use App\Enums\ReceptionRouting;
use App\Models\Concerns\HasTeam;
use Database\Factories\ReceptionCallFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A call answered by reception: the caller's basic details and the liaison it was passed to.
 *
 * @property int $id
 * @property int $team_id
 * @property int|null $received_by_id
 * @property int|null $people_id
 * @property int|null $company_id
 * @property string|null $caller_name
 * @property string|null $phone
 * @property string|null $phone_normalized
 * @property EnquiryCategory $category
 * @property string $reason
 * @property bool $is_urgent
 * @property ReceptionRouting $routing
 * @property int|null $assigned_user_id
 * @property int|null $enquiry_id
 * @property ReceptionCallStatus $status
 * @property string|null $pbx_linked_id
 * @property Carbon|null $transfer_answered_at
 * @property Carbon|null $closed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User|null $receivedBy
 * @property-read User|null $assignedUser
 * @property-read People|null $person
 * @property-read Company|null $company
 * @property-read Enquiry|null $enquiry
 */
final class ReceptionCall extends Model
{
    /** @use HasFactory<ReceptionCallFactory> */
    use HasFactory;

    use HasTeam;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'team_id',
        'received_by_id',
        'people_id',
        'company_id',
        'caller_name',
        'phone',
        'phone_normalized',
        'category',
        'reason',
        'is_urgent',
        'routing',
        'assigned_user_id',
        'enquiry_id',
        'status',
        'pbx_linked_id',
        'transfer_answered_at',
        'closed_at',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /**
     * @return BelongsTo<People, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(People::class, 'people_id');
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<Enquiry, $this>
     */
    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }

    /**
     * Give the call to a liaison. A new caller's enquiry follows the call when it was still with the receptionist.
     * Every liaison is offered a call sent to any free liaison, so the row is locked and a call someone else has
     * already taken is refused rather than quietly handed over.
     *
     * @throws ValidationException
     */
    public function passTo(User $liaison): void
    {
        DB::transaction(function () use ($liaison): void {
            $current = self::query()->lockForUpdate()->findOrFail($this->id);

            if ($current->assigned_user_id !== null && $current->assigned_user_id !== $liaison->id) {
                $takenBy = $current->assignedUser()->value('name') ?? 'another liaison';

                throw ValidationException::withMessages(['assigned_user_id' => "{$takenBy} has already taken this call."]);
            }

            $this->forceFill(['assigned_user_id' => $liaison->id])->save();

            $enquiry = $this->enquiry;

            if ($enquiry !== null && $enquiry->user_id === $current->received_by_id && $enquiry->user_id !== $liaison->id) {
                $enquiry->update(['user_id' => $liaison->id]);
            }
        });
    }

    public function isFromServiceUser(): bool
    {
        return $this->person !== null && $this->person->is_service_user;
    }

    /**
     * The caller's name as reception sees it: the record's name when the number is known.
     */
    public function callerLabel(): string
    {
        return $this->person->name ?? $this->company->name ?? $this->caller_name ?? 'Unknown caller';
    }

    /**
     * Managers and admins see every reception call; liaisons see the calls passed to them and the calls sent to
     * any free liaison that nobody has taken yet.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if ($user->hasAnyRole(['super_admin', 'admin', 'manager'])) {
            return;
        }

        $query->where(fn (Builder $calls): Builder => $calls
            ->where('reception_calls.assigned_user_id', $user->id)
            ->orWhere(fn (Builder $unassigned): Builder => $unassigned
                ->whereNull('reception_calls.assigned_user_id')
                ->where('reception_calls.routing', ReceptionRouting::AnyLiaison)));
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->where('reception_calls.status', '!=', ReceptionCallStatus::Closed);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => EnquiryCategory::class,
            'routing' => ReceptionRouting::class,
            'status' => ReceptionCallStatus::class,
            'is_urgent' => 'boolean',
            'transfer_answered_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }
}
