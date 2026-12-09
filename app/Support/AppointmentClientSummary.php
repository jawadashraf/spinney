<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\AttendanceStatus;
use App\Enums\InjectionHistory;
use App\Enums\SubstanceUseFrequency;
use App\Enums\ThirdPartyCarePlanStatus;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Filament\Resources\ServiceUsers\ServiceUserResource;
use App\Models\Note;
use App\Models\Schedule;
use App\Models\ServiceUser;
use App\Models\ServiceUserProfile;
use App\Models\ThirdPartyCarePlan;
use Illuminate\Support\Str;

/**
 * What a counsellor needs in front of them during a session: the client's support status, health and assessment
 * answers, care plans, their own earlier sessions with this client and the latest case notes. Restricted notes are
 * never included (the note scope hides them from counsellors; managers see only that one exists).
 */
final readonly class AppointmentClientSummary
{
    public const int LIMIT = 5;

    /**
     * @return array{
     *     name: string,
     *     profile_url: string,
     *     support_status: ?string,
     *     support_color: string,
     *     health: list<array{label: string, value: string}>,
     *     care_plans: list<array{provider: string, status: string, status_color: string, referral_date: ?string}>,
     *     sessions: list<array{date: string, attendance: string, attendance_color: string, next_step: ?string, url: string}>,
     *     notes: list<array{title: string, author: string, date: string, excerpt: ?string}>,
     * }|null
     */
    public static function for(Schedule $appointment): ?array
    {
        $serviceUserId = (int) ($appointment->metadata['service_user_id'] ?? 0);
        $serviceUser = $serviceUserId > 0 ? ServiceUser::query()->with('profile')->find($serviceUserId) : null;

        if (! $serviceUser instanceof ServiceUser) {
            return null;
        }

        $profile = $serviceUser->profile;

        return [
            'name' => (string) $serviceUser->name,
            'profile_url' => ServiceUserResource::getUrl('view', ['record' => $serviceUser]),
            'support_status' => $profile?->support_status?->getLabel(),
            'support_color' => $profile?->support_status?->getColor() ?? 'gray',
            'health' => $profile instanceof ServiceUserProfile ? self::health($profile) : [],
            'care_plans' => self::carePlans($serviceUser),
            'sessions' => self::earlierSessions($appointment, $serviceUserId),
            'notes' => self::recentNotes($serviceUser),
        ];
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    private static function health(ServiceUserProfile $profile): array
    {
        $rows = [
            'Addictions' => self::listOf($profile->getAttribute('addictions')),
            'Substances used' => self::listOf($profile->getAttribute('substances_used')),
            'How often' => SubstanceUseFrequency::tryFrom((string) $profile->getAttribute('frequency_of_use'))?->getLabel(),
            'Amount' => $profile->getAttribute('amount_of_use'),
            'Route' => self::listOf($profile->getAttribute('route_of_use')),
            'Overdosed in the last month' => $profile->getAttribute('overdosed_last_month') ? 'Yes' : null,
            'Injection history' => InjectionHistory::tryFrom((string) $profile->getAttribute('injection_history'))?->getLabel(),
            'Other issues' => self::listOf($profile->getAttribute('other_issues')),
            'GP' => $profile->getAttribute('registered_with_gp')
                ? (filled($profile->getAttribute('gp_name')) ? (string) $profile->getAttribute('gp_name') : 'Registered')
                : null,
        ];

        $health = [];

        foreach ($rows as $label => $value) {
            if (filled($value)) {
                $health[] = ['label' => $label, 'value' => (string) $value];
            }
        }

        return $health;
    }

    /**
     * @return list<array{provider: string, status: string, status_color: string, referral_date: ?string}>
     */
    private static function carePlans(ServiceUser $serviceUser): array
    {
        return ThirdPartyCarePlan::query()
            ->where('people_id', $serviceUser->getKey())
            ->orderByRaw('status in (?, ?) desc', [ThirdPartyCarePlanStatus::PENDING->value, ThirdPartyCarePlanStatus::IN_PROGRESS->value])
            ->latest('referral_date')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (ThirdPartyCarePlan $plan): array => [
                'provider' => (string) $plan->getAttribute('provider_name'),
                'status' => $plan->getAttribute('status')?->getLabel() ?? '-',
                'status_color' => $plan->getAttribute('status')?->getColor() ?? 'gray',
                'referral_date' => $plan->getAttribute('referral_date')?->format('d M Y'),
            ])
            ->values()
            ->all();
    }

    /**
     * Earlier sessions with this client that the signed-in user may open: a counsellor's own, or all for managers.
     *
     * @return list<array{date: string, attendance: string, attendance_color: string, next_step: ?string, url: string}>
     */
    private static function earlierSessions(Schedule $appointment, int $serviceUserId): array
    {
        return AppointmentResource::getEloquentQuery()
            ->where('metadata->service_user_id', $serviceUserId)
            ->whereKeyNot($appointment->getKey())
            ->where('start_date', '<=', $appointment->start_date)
            ->latest('start_date')
            ->limit(self::LIMIT)
            ->get()
            ->map(function (Schedule $session): array {
                $attendance = $session->getAttendance();

                return [
                    'date' => $session->start_date->format('D d M Y'),
                    'attendance' => $attendance?->getLabel() ?? $session->getAppointmentStatus()->getLabel(),
                    'attendance_color' => $attendance?->getColor() ?? 'gray',
                    'next_step' => $attendance === AttendanceStatus::ATTENDED ? ($session->metadata['next_step'] ?? null) : null,
                    'url' => AppointmentResource::getUrl('view', ['record' => $session]),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array{title: string, author: string, date: string, excerpt: ?string}>
     */
    private static function recentNotes(ServiceUser $serviceUser): array
    {
        return $serviceUser->notes()
            ->with('creator')
            ->latest('notes.created_at')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Note $note): array => [
                'title' => (string) $note->title,
                'author' => $note->creator->name ?? 'System',
                'date' => $note->created_at?->format('d M Y') ?? '',
                'excerpt' => $note->isRestricted() ? null : Str::limit(trim(strip_tags((string) $note->body)), 220),
            ])
            ->values()
            ->all();
    }

    private static function listOf(mixed $values): ?string
    {
        if (! is_array($values) || $values === []) {
            return null;
        }

        return implode(', ', array_map(fn (mixed $value): string => Str::headline((string) $value), $values));
    }
}
