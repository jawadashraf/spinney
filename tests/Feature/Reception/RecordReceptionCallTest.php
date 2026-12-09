<?php

declare(strict_types=1);

use App\Actions\Reception\AnswerReceptionCall;
use App\Actions\Reception\RecordReceptionCall;
use App\Actions\Reception\RequestReceptionCallBack;
use App\Enums\EnquiryCallType;
use App\Enums\EnquiryCategory;
use App\Enums\ReceptionCallStatus;
use App\Enums\ReceptionRouting;
use App\Enums\SupportStatus;
use App\Events\SafeguardingFlagRaised;
use App\Events\ServiceUserNeedsAttention;
use App\Filament\Pages\Reception;
use App\Livewire\App\Reception\IncomingReceptionCallPrompt;
use App\Models\CallPlan;
use App\Models\Enquiry;
use App\Models\People;
use App\Models\ReceptionCall;
use App\Models\Team;
use App\Models\User;
use App\Notifications\ReceptionCallNotification;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->team = Team::query()->where('name', 'Spinney Hill')->firstOrFail();
    setPermissionsTeamId($this->team->id);
    Filament::setCurrentPanel(Filament::getPanel('app'));

    $this->receptionist = signInToReceptionAs($this->team, 'reception');

    $this->liaison = User::factory()->create(['current_team_id' => $this->team->id, 'phone_extension' => '1001']);
    $this->liaison->assignRole('liaison');
    $this->otherLiaison = User::factory()->create(['current_team_id' => $this->team->id, 'phone_extension' => '1002']);
    $this->otherLiaison->assignRole('liaison');

    $this->serviceUser = People::factory()->serviceUser()->create(['team_id' => $this->team->id, 'phone' => '07700 900123']);
    CallPlan::factory()->create([
        'team_id' => $this->team->id,
        'people_id' => $this->serviceUser->id,
        'assigned_user_id' => $this->liaison->id,
    ]);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function receptionCallData(array $overrides = []): array
{
    return [
        'phone' => '07700 900999',
        'caller_name' => 'Sam Caller',
        'category' => EnquiryCategory::FAMILY_ADVICE->value,
        'reason' => 'Worried about their brother.',
        'is_urgent' => false,
        'routing' => ReceptionRouting::SpecificLiaison->value,
        ...$overrides,
    ];
}

it('sends a service user to their own liaison without opening an enquiry', function () {
    Notification::fake();

    $call = app(RecordReceptionCall::class)->handle($this->team, $this->receptionist, receptionCallData([
        'phone' => '07700900123',
        'routing' => ReceptionRouting::OwnLiaison->value,
    ]));

    expect($call->people_id)->toBe($this->serviceUser->id)
        ->and($call->assigned_user_id)->toBe($this->liaison->id)
        ->and($call->status)->toBe(ReceptionCallStatus::Transferring)
        ->and($call->enquiry_id)->toBeNull();

    Notification::assertSentTo($this->liaison, ReceptionCallNotification::class);
    Notification::assertNotSentTo($this->otherLiaison, ReceptionCallNotification::class);
});

it('opens an enquiry owned by the chosen liaison for a new caller', function () {
    $call = app(RecordReceptionCall::class)->handle($this->team, $this->receptionist, receptionCallData([
        'assigned_user_id' => $this->otherLiaison->id,
    ]));

    $enquiry = Enquiry::query()->findOrFail($call->enquiry_id);

    expect($call->people_id)->toBeNull()
        ->and($enquiry->user_id)->toBe($this->otherLiaison->id)
        ->and($enquiry->phone)->toBe('07700 900999')
        ->and($enquiry->category)->toBe(EnquiryCategory::FAMILY_ADVICE)
        ->and($enquiry->safeguarding_flags)->toBeFalse();
});

it('raises the safeguarding alert for an urgent new caller', function () {
    Event::fake([SafeguardingFlagRaised::class]);

    $call = app(RecordReceptionCall::class)->handle($this->team, $this->receptionist, receptionCallData([
        'is_urgent' => true,
        'assigned_user_id' => $this->liaison->id,
    ]));

    expect($call->enquiry->safeguarding_flags)->toBeTrue()
        ->and($call->enquiry->call_type)->toBe(EnquiryCallType::EMERGENCY);

    Event::assertDispatched(SafeguardingFlagRaised::class);
});

it('flags an urgent call from a service user as Urgent attention', function () {
    Event::fake([ServiceUserNeedsAttention::class]);

    app(RecordReceptionCall::class)->handle($this->team, $this->receptionist, receptionCallData([
        'phone' => '07700 900123',
        'is_urgent' => true,
        'routing' => ReceptionRouting::OwnLiaison->value,
    ]));

    $note = $this->serviceUser->notes()->latest('id')->firstOrFail();

    expect($note->support_status)->toBe(SupportStatus::UrgentAttention)
        ->and($note->creator_id)->toBe($this->receptionist->id);

    Event::assertDispatched(ServiceUserNeedsAttention::class, fn (ServiceUserNeedsAttention $event): bool => $event->status === SupportStatus::UrgentAttention);
});

it('refuses a transfer it cannot route', function (array $overrides) {
    expect(fn () => app(RecordReceptionCall::class)->handle($this->team, $this->receptionist, receptionCallData($overrides)))
        ->toThrow(ValidationException::class);

    expect(ReceptionCall::query()->count())->toBe(0);
})->with([
    'no liaison chosen' => [['assigned_user_id' => null]],
    'new caller has no liaison of their own' => [['routing' => ReceptionRouting::OwnLiaison->value]],
]);

it('gives a call sent to any free liaison, and its enquiry, to the liaison who answers', function () {
    Notification::fake();

    $call = app(RecordReceptionCall::class)->handle($this->team, $this->receptionist, receptionCallData([
        'routing' => ReceptionRouting::AnyLiaison->value,
    ]));

    expect($call->assigned_user_id)->toBeNull()
        ->and($call->enquiry->user_id)->toBe($this->receptionist->id);

    Notification::assertSentTo([$this->liaison, $this->otherLiaison], ReceptionCallNotification::class);

    app(AnswerReceptionCall::class)->handle($call, $this->otherLiaison);

    $call->refresh();

    expect($call->assigned_user_id)->toBe($this->otherLiaison->id)
        ->and($call->status)->toBe(ReceptionCallStatus::Connected)
        ->and($call->transfer_answered_at)->not->toBeNull()
        ->and($call->enquiry->user_id)->toBe($this->otherLiaison->id);
});

it('refuses a call another liaison has already taken', function () {
    $call = ReceptionCall::factory()->toAnyLiaison()->create(['team_id' => $this->team->id, 'received_by_id' => $this->receptionist->id]);
    $staleCopy = ReceptionCall::query()->findOrFail($call->id);

    app(AnswerReceptionCall::class)->handle($call, $this->liaison);

    expect(fn () => app(AnswerReceptionCall::class)->handle($staleCopy, $this->otherLiaison))
        ->toThrow(ValidationException::class, $this->liaison->name.' has already taken this call.');

    expect($call->refresh()->assigned_user_id)->toBe($this->liaison->id);
});

it('asks the chosen liaison to ring back when nobody answers', function () {
    Notification::fake();

    $call = ReceptionCall::factory()->toAnyLiaison()->create(['team_id' => $this->team->id, 'received_by_id' => $this->receptionist->id]);

    app(RequestReceptionCallBack::class)->handle($call, $this->liaison);

    expect($call->refresh()->status)->toBe(ReceptionCallStatus::CallBack)
        ->and($call->assigned_user_id)->toBe($this->liaison->id);

    Notification::assertSentTo($this->liaison, ReceptionCallNotification::class, fn (ReceptionCallNotification $notification): bool => $notification->kind === ReceptionCallNotification::CALL_BACK);
});

it('shows reception that the caller is a service user and pre-selects their liaison', function () {
    livewire(Reception::class)
        ->fillForm(['phone' => '07700 900123'])
        ->assertSee('Service user: '.$this->serviceUser->name)
        ->assertSee('ext 1001')
        ->assertFormSet(['routing' => ReceptionRouting::OwnLiaison->value]);
});

it('saves the call from the Reception page and clears the form', function () {
    livewire(Reception::class)
        ->fillForm(receptionCallData(['assigned_user_id' => $this->liaison->id]))
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified()
        ->assertFormSet(['phone' => '', 'reason' => null]);

    expect(ReceptionCall::query()->where('received_by_id', $this->receptionist->id)->count())->toBe(1);
});

it('requires the reason and category on the Reception page', function () {
    livewire(Reception::class)
        ->fillForm(receptionCallData(['reason' => null, 'category' => null]))
        ->call('save')
        ->assertHasFormErrors(['reason' => 'required', 'category' => 'required']);

    expect(ReceptionCall::query()->count())->toBe(0);
});

it('shows a liaison only their own calls and untaken calls for any free liaison', function () {
    $mine = ReceptionCall::factory()->create(['team_id' => $this->team->id, 'assigned_user_id' => $this->liaison->id]);
    $untaken = ReceptionCall::factory()->toAnyLiaison()->create(['team_id' => $this->team->id]);
    $theirs = ReceptionCall::factory()->create(['team_id' => $this->team->id, 'assigned_user_id' => $this->otherLiaison->id]);

    $visible = ReceptionCall::query()->visibleTo($this->liaison)->pluck('id')->all();

    expect($visible)->toContain($mine->id, $untaken->id)
        ->not->toContain($theirs->id);
});

it('pops up a transfer for the liaison once', function () {
    ReceptionCall::factory()->create(['team_id' => $this->team->id, 'assigned_user_id' => $this->liaison->id, 'caller_name' => 'Pat Caller']);

    actingAs($this->liaison);

    $prompt = livewire(IncomingReceptionCallPrompt::class)
        ->call('checkForTransfers')
        ->assertNotified('Reception is transferring Pat Caller');

    $prompt->call('checkForTransfers')->assertNotNotified();
});
