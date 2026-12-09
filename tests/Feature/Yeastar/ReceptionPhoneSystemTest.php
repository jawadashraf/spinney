<?php

declare(strict_types=1);

use App\Enums\PbxCallResult;
use App\Enums\ReceptionRouting;
use App\Filament\Pages\Reception;
use App\Models\Call;
use App\Models\CallPlan;
use App\Models\PbxCallLog;
use App\Models\People;
use App\Models\Team;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    Notification::fake();
    $this->travelTo('2026-10-07 10:00:00');

    $this->team = Team::query()->where('name', 'Spinney Hill')->firstOrFail();
    setPermissionsTeamId($this->team->id);
    Filament::setCurrentPanel(Filament::getPanel('app'));

    $this->liaison = User::factory()->create(['current_team_id' => $this->team->id, 'phone_extension' => '1001']);
    $this->liaison->assignRole('liaison');

    $this->serviceUser = People::factory()->serviceUser()->create(['team_id' => $this->team->id, 'phone' => '07438 356414']);
    CallPlan::factory()->create([
        'team_id' => $this->team->id,
        'people_id' => $this->serviceUser->id,
        'assigned_user_id' => $this->liaison->id,
    ]);
});

function screenPopFor(Team $team, string $contactKey): string
{
    return route('filament.app.pages.screen-pop', ['tenant' => $team->slug, 'contact' => $contactKey]);
}

it('logs a call answered by reception without counting it as liaison work', function () {
    $receptionist = signInToReceptionAs($this->team, 'reception');
    // The call plan's first call is due today, so a liaison taking this call would add an attempt to it.
    $dueCall = Call::query()->where('people_id', $this->serviceUser->id)->dueByEndOfUkDay()->sole();
    $startedAt = now()->subMinutes(3)->timestamp;

    $this->withHeaders(yeastarHeaders($this->team->id))
        ->postJson(route('yeastar.call-journal.store'), [
            'linked_id' => '1791457200.201',
            'direction' => 'inbound',
            'disposition' => 'ANSWERED',
            'status' => 'Completed',
            'talk_duration_sec' => '60',
            'started_at' => (string) $startedAt,
            'ended_at' => (string) ($startedAt + 70),
            'crm_user_id' => (string) $receptionist->id,
            'contact_id' => 'person-'.$this->serviceUser->id,
            'contact_number' => '+447438356414',
        ])
        ->assertCreated();

    $log = PbxCallLog::query()->where('linked_id', '1791457200.201')->sole();

    expect($log->user_id)->toBe($receptionist->id)
        ->and($log->people_id)->toBe($this->serviceUser->id)
        ->and($log->result)->toBe(PbxCallResult::LoggedOnly)
        ->and($log->call_id)->toBeNull()
        ->and($log->call_attempt_id)->toBeNull();

    expect($dueCall->refresh()->attempt_count)->toBe(0)
        ->and($dueCall->attempts()->count())->toBe(0);
});

it('sends reception from the screen pop to the Reception page with the caller filled in', function () {
    signInToReceptionAs($this->team, 'reception');

    $this->get(screenPopFor($this->team, 'person-'.$this->serviceUser->id))
        ->assertRedirect(Reception::getUrl(['contact' => 'person-'.$this->serviceUser->id]));
});

it('sends a manager covering reception to the call due today, not the Reception page', function () {
    signInToReceptionAs($this->team, 'manager');
    $dueCall = Call::query()->where('people_id', $this->serviceUser->id)->dueByEndOfUkDay()->sole();

    $this->get(screenPopFor($this->team, 'person-'.$this->serviceUser->id))
        ->assertRedirect(route('filament.app.resources.calls.view', ['tenant' => $this->team->slug, 'record' => $dueCall->id]));
});

it('sends an unrecognised contact to the Reception page for reception and to the home page for everyone else', function (string $role, Closure $expectedUrl) {
    signInToReceptionAs($this->team, $role);

    $this->get(screenPopFor($this->team, 'person-999999'))
        ->assertRedirect($expectedUrl($this->team));
})->with([
    'reception' => ['reception', fn (Team $team): string => route('filament.app.pages.reception', ['tenant' => $team->slug])],
    'liaison' => ['liaison', fn (Team $team): string => Filament::getPanel('app')->getUrl($team)],
]);

it('does not open another team\'s contact from the screen pop', function () {
    $otherTeamPerson = People::factory()->serviceUser()->create(['phone' => '07700 900555']);
    signInToReceptionAs($this->team, 'reception');

    $this->get(screenPopFor($this->team, 'person-'.$otherTeamPerson->id))
        ->assertRedirect(route('filament.app.pages.reception', ['tenant' => $this->team->slug]));
});

it('fills the Reception page from the screen pop contact and picks their liaison', function () {
    signInToReceptionAs($this->team, 'reception');

    Livewire::withQueryParams(['contact' => 'person-'.$this->serviceUser->id])
        ->test(Reception::class)
        ->assertFormSet([
            'phone' => '07438 356414',
            'routing' => ReceptionRouting::OwnLiaison->value,
        ])
        ->assertSee('Service user: '.$this->serviceUser->name)
        ->assertSee('ext 1001');
});

it('never puts the caller\'s number in the screen pop URL', function () {
    $url = $this->withHeaders(yeastarHeaders($this->team->id))
        ->getJson(route('yeastar.contacts.lookup', ['phone' => '+447438356414']))
        ->assertOk()
        ->json('data.0.url');

    expect($url)->toBe(screenPopFor($this->team, 'person-'.$this->serviceUser->id))
        ->not->toContain('7438356414');
});
