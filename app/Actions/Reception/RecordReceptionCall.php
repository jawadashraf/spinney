<?php

declare(strict_types=1);

namespace App\Actions\Reception;

use App\Enums\CallerType;
use App\Enums\CreationSource;
use App\Enums\EnquiryCallType;
use App\Enums\EnquiryCategory;
use App\Enums\EnquiryDirection;
use App\Enums\EnquirySourceType;
use App\Enums\EnquiryStatus;
use App\Enums\NoteVisibility;
use App\Enums\ReceptionCallStatus;
use App\Enums\ReceptionRouting;
use App\Enums\SupportStatus;
use App\Models\Company;
use App\Models\Enquiry;
use App\Models\Note;
use App\Models\People;
use App\Models\ReceptionCall;
use App\Models\ServiceUser;
use App\Models\Team;
use App\Models\User;
use App\Notifications\ReceptionCallNotification;
use App\Support\PhoneNumber;
use App\Support\ReceptionDirectory;
use App\Support\ServiceUserSupportStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves what reception took down on a call and tells the liaison the call is coming.
 *
 * A caller who is not a service user also gets an enquiry, owned by the liaison (or by the receptionist until a
 * free liaison picks the call up), so new callers follow the normal enquiry process. An urgent call raises the
 * existing alerts: Urgent attention on a service user, or a safeguarding enquiry for anyone else.
 */
final readonly class RecordReceptionCall
{
    /**
     * @param  array{phone?: string|null, caller_name?: string|null, category: EnquiryCategory|string, reason: string, is_urgent?: bool|null, routing: ReceptionRouting|string, assigned_user_id?: int|string|null}  $data
     *
     * @throws ValidationException
     */
    public function handle(Team $team, User $receptionist, array $data): ReceptionCall
    {
        $contact = ReceptionDirectory::identify($team, $data['phone'] ?? null);
        $routing = $data['routing'] instanceof ReceptionRouting ? $data['routing'] : ReceptionRouting::from($data['routing']);
        $category = $data['category'] instanceof EnquiryCategory ? $data['category'] : EnquiryCategory::from($data['category']);
        $isUrgent = (bool) ($data['is_urgent'] ?? false);
        $liaison = $this->resolveLiaison($routing, $contact, $data['assigned_user_id'] ?? null);
        $isServiceUser = $contact instanceof People && $contact->is_service_user;

        $call = DB::transaction(function () use ($team, $receptionist, $data, $contact, $routing, $category, $isUrgent, $liaison, $isServiceUser): ReceptionCall {
            $call = ReceptionCall::query()->create([
                'team_id' => $team->id,
                'received_by_id' => $receptionist->id,
                'people_id' => $contact instanceof People ? $contact->id : null,
                'company_id' => $contact instanceof Company ? $contact->id : null,
                'caller_name' => filled($data['caller_name'] ?? null) ? mb_trim((string) $data['caller_name']) : null,
                'phone' => filled($data['phone'] ?? null) ? mb_trim((string) $data['phone']) : null,
                'phone_normalized' => PhoneNumber::normalize($data['phone'] ?? null),
                'category' => $category,
                'reason' => mb_trim($data['reason']),
                'is_urgent' => $isUrgent,
                'routing' => $routing,
                'assigned_user_id' => $liaison?->id,
                'status' => ReceptionCallStatus::Transferring,
            ]);

            if (! $isServiceUser) {
                $call->update(['enquiry_id' => $this->createEnquiry($call, $receptionist, $liaison)->id]);
            } elseif ($isUrgent) {
                $this->flagServiceUser($call, $receptionist);
            }

            return $call;
        });

        $recipients = $liaison !== null ? collect([$liaison]) : ReceptionDirectory::liaisons()->get();
        $recipients->each(fn (User $recipient) => $recipient->notify(new ReceptionCallNotification($call)));

        return $call;
    }

    /**
     * @throws ValidationException
     */
    private function resolveLiaison(ReceptionRouting $routing, People|Company|null $contact, int|string|null $chosenId): ?User
    {
        return match ($routing) {
            ReceptionRouting::AnyLiaison => null,
            ReceptionRouting::OwnLiaison => ($contact instanceof People ? ReceptionDirectory::liaisonFor($contact) : null)
                ?? throw ValidationException::withMessages(['routing' => 'This caller has no liaison. Choose a liaison or any free liaison.']),
            ReceptionRouting::SpecificLiaison => (is_numeric($chosenId) ? ReceptionDirectory::liaisons()->whereKey((int) $chosenId)->first() : null)
                ?? throw ValidationException::withMessages(['assigned_user_id' => 'Choose a liaison to transfer the call to.']),
        };
    }

    private function createEnquiry(ReceptionCall $call, User $receptionist, ?User $liaison): Enquiry
    {
        $callerNote = 'Taken by reception ('.$receptionist->name.').'
            .($call->caller_name !== null ? "\nCaller: ".$call->caller_name : '')
            .($call->company !== null ? "\nCompany: ".$call->company->name : '');

        return Enquiry::query()->create([
            'team_id' => $call->team_id,
            'user_id' => $liaison->id ?? $receptionist->id,
            'creator_id' => $receptionist->id,
            'people_id' => $call->people_id,
            'phone' => $call->phone,
            'caller_note' => $callerNote,
            'category' => $call->category,
            'reason_for_contact' => $call->reason,
            'safeguarding_flags' => $call->is_urgent,
            'occurred_at' => $call->created_at,
            'status' => EnquiryStatus::OPEN,
            'source' => EnquirySourceType::PHONE,
            'direction' => EnquiryDirection::INBOUND,
            'call_type' => $call->is_urgent ? EnquiryCallType::EMERGENCY : EnquiryCallType::GENERAL,
            'caller_type' => $call->people_id !== null ? CallerType::KNOWN_PERSON : null,
        ]);
    }

    private function flagServiceUser(ReceptionCall $call, User $receptionist): void
    {
        $serviceUser = ServiceUser::query()->find($call->people_id);

        if ($serviceUser === null) {
            return;
        }

        /** @var Note $note */
        $note = $serviceUser->notes()->create([
            'title' => 'Urgent call taken by reception – '.$call->created_at->format('d M Y, H:i'),
            'body' => '<p><strong>'.e($call->category->getLabel()).'</strong></p><p>'.nl2br(e($call->reason)).'</p>',
            'team_id' => $call->team_id,
            'creator_id' => $receptionist->id,
            'creation_source' => CreationSource::WEB,
            'support_status' => SupportStatus::UrgentAttention,
            'visibility' => NoteVisibility::Standard,
        ], ['team_id' => $call->team_id]);

        ServiceUserSupportStatus::flag($serviceUser, $note, SupportStatus::UrgentAttention);
    }
}
