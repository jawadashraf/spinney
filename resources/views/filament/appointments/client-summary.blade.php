@php
    /** @var array|null $summary */
    $summary = $getState();
@endphp

@if ($summary === null)
    <p class="text-sm text-gray-500 dark:text-gray-400">No service user is linked to this appointment.</p>
@else
    <div class="space-y-6 text-sm">
        <div class="flex flex-wrap items-center gap-3">
            <a href="{{ $summary['profile_url'] }}" class="font-semibold text-primary-600 hover:underline dark:text-primary-400">
                {{ $summary['name'] }}
            </a>
            @if ($summary['support_status'])
                <x-filament::badge :color="$summary['support_color']">{{ $summary['support_status'] }}</x-filament::badge>
            @endif
            <a href="{{ $summary['profile_url'] }}" class="text-xs text-gray-500 hover:underline dark:text-gray-400">
                Open full record (notes, care plans, history) &rarr;
            </a>
        </div>

        <section>
            <h4 class="mb-2 font-medium text-gray-950 dark:text-white">Health and assessment</h4>
            @forelse ($summary['health'] as $row)
                <div class="flex gap-3 py-1">
                    <span class="w-48 shrink-0 text-gray-500 dark:text-gray-400">{{ $row['label'] }}</span>
                    <span class="text-gray-950 dark:text-white">{{ $row['value'] }}</span>
                </div>
            @empty
                <p class="text-gray-500 dark:text-gray-400">No assessment recorded yet.</p>
            @endforelse
        </section>

        <section>
            <h4 class="mb-2 font-medium text-gray-950 dark:text-white">Care plans</h4>
            @forelse ($summary['care_plans'] as $plan)
                <div class="flex flex-wrap items-center gap-3 py-1">
                    <span class="text-gray-950 dark:text-white">{{ $plan['provider'] }}</span>
                    <x-filament::badge :color="$plan['status_color']">{{ $plan['status'] }}</x-filament::badge>
                    @if ($plan['referral_date'])
                        <span class="text-gray-500 dark:text-gray-400">Referred {{ $plan['referral_date'] }}</span>
                    @endif
                </div>
            @empty
                <p class="text-gray-500 dark:text-gray-400">No care plans.</p>
            @endforelse
        </section>

        <section>
            <h4 class="mb-2 font-medium text-gray-950 dark:text-white">Earlier sessions</h4>
            @forelse ($summary['sessions'] as $session)
                <div class="py-1">
                    <div class="flex flex-wrap items-center gap-3">
                        <a href="{{ $session['url'] }}" class="text-primary-600 hover:underline dark:text-primary-400">{{ $session['date'] }}</a>
                        <x-filament::badge :color="$session['attendance_color']">{{ $session['attendance'] }}</x-filament::badge>
                    </div>
                    @if ($session['next_step'])
                        <p class="mt-1 text-gray-600 dark:text-gray-300">Next step: {{ $session['next_step'] }}</p>
                    @endif
                </div>
            @empty
                <p class="text-gray-500 dark:text-gray-400">This is the first session.</p>
            @endforelse
        </section>

        <section>
            <h4 class="mb-2 font-medium text-gray-950 dark:text-white">Latest case notes</h4>
            @forelse ($summary['notes'] as $note)
                <div class="border-b border-gray-100 py-2 last:border-0 dark:border-white/10">
                    <p class="font-medium text-gray-950 dark:text-white">{{ $note['title'] }}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ $note['author'] }} &middot; {{ $note['date'] }}</p>
                    @if ($note['excerpt'] === null)
                        <p class="mt-1 text-gray-500 dark:text-gray-400">Restricted note: open it from the client record.</p>
                    @elseif ($note['excerpt'] !== '')
                        <p class="mt-1 text-gray-700 dark:text-gray-300">{{ $note['excerpt'] }}</p>
                    @endif
                </div>
            @empty
                <p class="text-gray-500 dark:text-gray-400">No case notes yet.</p>
            @endforelse
        </section>
    </div>
@endif
