# Blueprint: Reception on the phone system (step 6)

## Overview

Steps 1–5 (commit `e44801f3`) gave reception a Reception page, `reception_calls`, liaison notifications and a
Reception calls list. Reception still has no presence on the Yeastar PBX: their extension cannot be mapped, so
Linkus does no lookup, screen pop or call journal for them. This Blueprint connects reception to the PBX.

| Part | Outcome |
| ---- | ------- |
| A | Reception users appear in the PBX's User Association list, so their extensions can be mapped. |
| B | Calls journalled from a reception extension are logged against the receptionist and never touch liaison calls. |
| C | The screen pop opens the Reception page, already filled in, for reception; everyone else keeps today's destination. |
| D | The PBX's record of the call is tied to the reception call, and a liaison answering the transfer marks it answered automatically. |

**Platform:** Laravel 13, PHP 8.5, Filament v5.12.5 (resolved from `vendor/`), Livewire 4, Pest 4, Spatie Permission
with teams. Panel `app`, tenant `App\Models\Team`.

**How syntax was verified:** against the installed Filament v5.12.5 source (`Filament\Pages\Page::getUrl()`
signature, `$shouldRegisterNavigation`) and the existing integration code. Boost `search-docs` was not run.
Documentation URLs are given as backup.

### Out of scope

- Any change to the PBX template `docs/yeaster call setup/Spinney.xml`. Nothing here needs a template change or a
  re-upload.
- Screen pop for numbers Spinney doesn't recognise. The PBX gets no URL for those (`UnknownContactController`
  returns an id only), so reception types the number in, as today.
- Setting a reception call to "call back" automatically when a transfer is not answered. The receptionist still
  clicks **No answer – call back**.
- The staff guide (`docs/yeaster call setup/Spinney phone system guide.md`). It needs a reception section, but write
  it only if the user asks for it.

### Field-test gate (do this before relying on Part D)

Yeastar's CRM template reference documents `{{.LinkedId}}` only as "the unique ID of the call". It does not say
whether the liaison's leg of a transferred call keeps the receptionist's `LinkedId`. Part D's automatic "liaison
answered" depends on it. Part D is built so that nothing breaks if the IDs differ: the automatic step never fires and
reception clicks **Liaison answered** as they do now.

Procedure once Parts A–C are deployed to staging:

1. In Spinney, give a test user the `reception` role. In the PBX, map their extension under User Association.
2. Call the reception extension from an outside phone, save the call on the Reception page, then do a blind
   transfer to a liaison extension. The liaison answers.
3. Repeat with an attended transfer.
4. Run `select linked_id, crm_user_id, user_id, disposition from pbx_call_logs order by id desc limit 6;` on
   staging (read-only).
5. Record the result in `.ai/rules` with `record-rule`: whether the two legs share `linked_id` for blind and for
   attended transfers.

---

## 1. Commands

```bash
php artisan make:filament-page ScreenPop --no-interaction
php artisan make:class Support/PhoneSystemUsers --no-interaction
php artisan make:class Support/ScreenPopDestination --no-interaction
php artisan make:class Actions/Reception/LinkReceptionCallToPhoneLog --no-interaction
php artisan make:test --pest Yeastar/ReceptionPhoneSystemTest --no-interaction
```

No migrations. `reception_calls.pbx_linked_id` (string 100, indexed) already exists. So do `pbx_call_logs.user_id` and
`pbx_call_logs.enquiry_id`.

After `make:filament-page`, delete the generated Blade view and do not set `$view`. The page redirects in `mount()`
and never renders. If the generator requires a view, keep `protected string $view` pointing at the generated file,
but leave the file empty.

---

## 2. Models and support classes

### 2.1 `App\Support\PhoneSystemUsers` (new)

`final class`. The one rule for "who the phone system knows about". Use it in Parts A and B.

```php
/** Roles whose extensions the PBX may map to a Spinney user. */
public const array ROLES = [...Call::ASSIGNABLE_ROLES, ReceptionPermissions::ROLE];

/**
 * Everyone the PBX may map, including deactivated staff, so old calls still resolve.
 *
 * @return Builder<User>
 */
public static function query(): Builder
// User::query()->whereHas('roles', fn (Builder $roles): Builder => $roles->whereIn('name', self::ROLES))

/**
 * Staff who can be mapped now: deactivated users are left out (rule: pick-lists exclude deactivated users).
 *
 * @return Builder<User>
 */
public static function mappable(): Builder
// self::query()->whereNull('users.deactivated_at')

/** Whether the user's calls count as liaison work (attempts, notes prompts). */
public static function takesLiaisonCalls(User $user): bool
// $user->hasAnyRole(Call::ASSIGNABLE_ROLES)
```

Imports: `App\Models\Call`, `App\Models\User`, `App\Support\ReceptionPermissions`,
`Illuminate\Database\Eloquent\Builder`.

`whereHas('roles')` relies on the Spatie team id already set. `AuthenticateYeastar` calls
`setPermissionsTeamId($team->id)` for every `/api/yeastar/*` request, and `LogPhoneSystemCall::handle()` sets it again.
Do not add another call.

### 2.2 `App\Support\ScreenPopDestination` (new)

`final class`. Move `App\Http\Resources\Yeastar\ContactResource::screenPopUrl()` here **unchanged in behaviour**:

```php
/**
 * Where a call with this contact opens for staff who handle it: a service user's call due today, otherwise their
 * record, the person's record, or the company's record.
 */
public static function for(People|Company $contact, Team $team): string
```

It still expects `$contact->calls` to be loaded for service users. Today only the private
`App\Support\PhoneContacts::merge()` loads them, with `calls` constrained to `->dueByEndOfUkDay()->orderBy('calls.due_at')`.
`PhoneContacts::find()`, which the screen pop page uses, does not load them. Extract that closure into
`public static function loadDueCalls(People|EloquentCollection $people): void` on `PhoneContacts`. Call it from
`merge()` (no change in behaviour there), and at the start of `ScreenPopDestination::for()` when `$contact` is a
`People` whose `calls` relation is not loaded (`! $contact->relationLoaded('calls')`). Do not write a second "due
today" rule.

### 2.3 `App\Models\ReceptionCall` (modify)

Add a scope used by Part D:

```php
/**
 * Reception calls not yet tied to a PBX call.
 */
#[Scope]
protected function unlinked(Builder $query): void
// $query->whereNull('pbx_linked_id')
```

No other model changes.

---

## 3. Part A: reception in the User Association list

### 3.1 `App\Http\Controllers\Api\Yeastar\UserController::index()` (modify)

- **Modify:** replace `CallResource::scopeAssignableUsers(User::query())` with `PhoneSystemUsers::mappable()`. Keep
  `->orderBy('first_name')->orderBy('last_name')`.
- **Do not change** `CallResource::scopeAssignableUsers()`. It decides who can be given liaison calls, and reception
  must stay out of it.
- Update the method's docblock to "Staff whose extensions the PBX may map: call staff and reception."
- `App\Http\Resources\Yeastar\UserResource` is unchanged. Update its docblock from "A liaison…" to "A member of staff…".

---

## 4. Part B: reception's calls are logged, never counted as liaison work

### 4.1 `App\Actions\Calls\LogPhoneSystemCall` (modify)

**Rule:** the PBX user (`crm_user_id`) is resolved with `PhoneSystemUsers::query()`. The log records that user in
`user_id`. The log is applied to a service user's open liaison `Call` **only if**
`PhoneSystemUsers::takesLiaisonCalls($user)`.

Steps:

1. Rename `findLiaison()` to `findPhoneUser()`. Body: `ctype_digit` guard unchanged, then
   `PhoneSystemUsers::query()->whereKey((int) $crmUserId)->first()`.
2. In `handle()`:
   ```php
   $phoneUser = $this->findPhoneUser($crmUserId);
   $liaison = $phoneUser !== null && PhoneSystemUsers::takesLiaisonCalls($phoneUser) ? $phoneUser : null;
   ```
   Set `'user_id' => $phoneUser?->id`. Leave the `$call = $liaison !== null && ...` expression and everything after it
   unchanged.
3. After the transaction returns the newly saved log (**not** on the `findExisting()` early return, and **not** in the
   `UniqueConstraintViolationException` branch), call `app(LinkReceptionCallToPhoneLog::class)->fromPhoneLog($log)`
   (Part D).

**Consistency check:** a reception extension answering a service user who has a call due today. Before this change,
the log has `user_id = null` and no attempt. After it, the log has `user_id = receptionist`, still no attempt, and
`result = logged_only`. A user with both `reception` and `liaison` roles counts as a liaison, which is intended.
`CallEndedNotesPrompt::shouldRender()` needs `ViewAny:Call`, which reception lacks, so reception never gets the
notes prompt. No change is needed there.

---

## 5. Part C: role-aware screen pop

### 5.1 Page: `ScreenPop` (new)

```
Page: ScreenPop
  Command: php artisan make:filament-page ScreenPop --no-interaction
  Location: App\Filament\Pages\ScreenPop  (final class, extends Filament\Pages\Page)
  Docs: https://filamentphp.com/docs/5.x/navigation/custom-pages
  Slug: protected static ?string $slug = 'screen-pop';
  Navigation: protected static bool $shouldRegisterNavigation = false;
  Authorization: canAccess() returns true for any signed-in panel user. The page reveals nothing itself; every
    destination page does its own authorization.
  Query string: ?contact={PhoneContacts::key()} e.g. person-12, company-5. Never a phone number.
  Content: none. mount() always redirects.
```

`mount()` behaviour, in this order:

1. `$team = Filament::getTenant()` (a `Team`). `$user = auth()->user()` (a `User`).
2. `$contact = PhoneContacts::find($team, request()->query('contact'))`. `PhoneContacts::find()` is already
   team-scoped and returns `null` for unknown or foreign keys.
3. If `$user->isReceptionOnly()`:
   `$this->redirect(Reception::getUrl($contact !== null ? ['contact' => PhoneContacts::key($contact)] : []))` and return.
4. Else, if `$contact !== null`: `$this->redirect(ScreenPopDestination::for($contact, $team))` and return.
5. Else: `$this->redirect(Filament::getUrl($team))`.

Use a plain redirect, not `navigate: true`. The PBX opens this URL in a fresh browser tab. Docs:
https://livewire.laravel.com/docs/redirecting

**Why a redirect page:** the PBX copies each contact, URL included, into its own directory and shows that one URL to
whoever answers. The URL cannot depend on who answers, so the decision happens in Spinney, which knows who is signed in.

### 5.2 `App\Http\Resources\Yeastar\ContactResource` (modify)

- **Modify** `'url'` to `ScreenPop::getUrl(['contact' => PhoneContacts::key($contact)], panel: 'app', tenant: $team)`.
- **Remove** `screenPopUrl()`. Its logic now lives in `ScreenPopDestination::for()`.
- Update the class docblock: the URL goes through the screen pop page, which sends reception to the Reception page.

Rollout note: the PBX refreshes a synced contact's URL on its next lookup of that contact. Until then, old direct URLs
keep working for liaisons, and reception would hit a 403 on them. Spinney needs no action for this.

### 5.3 `App\Filament\Pages\Reception::mount()` (modify)

- **Add:** read `request()->query('contact')`. If set, resolve it with `PhoneContacts::find($this->team(), ...)`. If
  found, set `phone` to the contact's `phone` (the display value, falling back to `phone_normalized`). Then apply the
  same routing default the phone field's `afterStateUpdated` applies: their own liaison when the caller is a service
  user with one, otherwise `ReceptionRouting::SpecificLiaison`. Read the existing `afterStateUpdated` closure and
  extract it into a private method that both use. Do not duplicate it.
- **Keep** the existing `?phone=` support.
- If both are present, `contact` wins.

**Consistency check:** opening `/reception?contact=person-12` must produce the same form state as typing that
person's number and leaving the field. Test both paths and compare them (§8 test C3).

---

## 6. Part D: tie the PBX call to the reception call

### 6.1 `App\Actions\Reception\LinkReceptionCallToPhoneLog` (new)

`final readonly class`. Inject `AnswerReceptionCall`.

**Matching rule** (one private method, used by both entry points). A reception call `R` and a PBX log `L` belong
together when all of these hold:

- `L.team_id = R.team_id`
- `L.user_id = R.received_by_id`
- `L.direction = inbound`
- `R.pbx_linked_id` is null, and no other reception call already has `pbx_linked_id = L.linked_id`
- `R.created_at` is between `L.started_at − 1 minute` and `(L.ended_at ?? L.started_at) + 10 minutes`
- the numbers do not conflict: `R.phone_normalized` is null, or `L.contact_number` is null, or the two are equal

```php
/**
 * The receptionist's leg has just been journalled. Find the reception call they saved during it. Or a liaison's
 * leg has been journalled: mark the reception call they took as answered.
 */
public function fromPhoneLog(PbxCallLog $log): void

/**
 * Reception saved the call after the PBX had already journalled their leg.
 */
public function fromReceptionCall(ReceptionCall $call): void
```

`fromPhoneLog($log)`:

1. Return early if `$log->user_id === null`.
2. If the log's user `isReceptionOnly()` or has the reception role and no liaison role:
   - Find `R`: `ReceptionCall::query()->unlinked()` plus the matching rule, ordered by `created_at` ascending, then
     `id`, and take the first.
   - If found, `link(R, L)`.
3. Else, if the user has a role in `ReceptionPermissions::LIAISON_ROLES` and `$log->isAnswered()`:
   - Find `R` where `team_id` matches, `pbx_linked_id = $log->linked_id`, and
     `status = ReceptionCallStatus::Transferring`. If found, `answer(R, user)`.

`fromReceptionCall($call)`:

1. Find `L`: an inbound `PbxCallLog` that passes the matching rule against `$call`, ordered by `started_at`
   descending, then `id` descending, first.
2. If found, `link($call, L)`.

`private function link(ReceptionCall $call, PbxCallLog $log): void`:

1. `$call->update(['pbx_linked_id' => $log->linked_id])`.
2. If `$call->enquiry_id !== null` and `$log` has no `people_id`, no `company_id` and no `enquiry_id`, then
   `$log->update(['enquiry_id' => $call->enquiry_id])`. This takes the call off **Unmatched calls**.
3. Look for a liaison leg that arrived first: an answered `PbxCallLog` with the same `team_id` and `linked_id` whose
   user has a role in `LIAISON_ROLES`, latest first. If there is one and `$call->status` is `Transferring`, call
   `answer($call, that user)`.

`private function answer(ReceptionCall $call, User $liaison): void`:
`try { $this->answerReceptionCall->handle($call, $liaison); } catch (ValidationException) { /* another liaison already has it: leave it */ }`

**Failure isolation:** the PBX must always get its 201. In `LogPhoneSystemCall`, wrap the call to `fromPhoneLog()` in
`try { … } catch (Throwable $exception) { report($exception); }`. In `RecordReceptionCall`, wrap `fromReceptionCall()`
the same way, so a linking failure never loses the receptionist's saved call.

### 6.2 `App\Actions\Reception\RecordReceptionCall` (modify)

After the transaction and **before** the notifications, call `fromReceptionCall($call)`, wrapped as above. Running
before notifying means that if the PBX already reports the liaison answered, the call is `Connected` when liaisons
look.

### 6.3 Lifecycle

| Order of arrival | Result |
| ---------------- | ------ |
| Reception saves → reception leg journalled → liaison leg journalled | Linked at step 2, answered at step 3. |
| Reception leg journalled → reception saves → liaison leg journalled | Linked when the call is saved, answered when the liaison leg arrives. |
| Reception leg journalled → liaison leg journalled → reception saves | Linked and answered when the call is saved (`link()` step 3). |
| Liaison leg is `NO ANSWER` / `BUSY` | Stays `Transferring`. The receptionist uses **No answer – call back**. |
| The legs don't share `linked_id` (see gate) | The link still happens. Automatic answer never fires, so the button is used. |
| PBX retries the same journal | `findExisting()` returns early, and linking is not repeated. |

---

## 7. Authorization

| Who | What changes |
| --- | ------------ |
| Reception | Can open `ScreenPop` (redirects only to Reception). Nothing else opens; the existing panel-wide access test must still pass. |
| Liaisons, managers, admins | `ScreenPop` sends them where the contact URL went before. |
| PBX (`yeastar` middleware) | `/api/yeastar/users` now also returns active reception users. No new endpoint. |

Add `ScreenPop::class` to the list of pages reception may open in
`tests/Feature/Reception/ReceptionAccessTest.php` (the test that walks every resource and page).

---

## 8. Tests

File: `tests/Feature/Yeastar/ReceptionPhoneSystemTest.php`, plus additions named below. Follow the existing
`tests/Feature/Yeastar/*Test.php`: team `Team::query()->where('name', 'Spinney Hill')->firstOrFail()`, requests with
`yeastarHeaders($team->id)`, users via `signInToReceptionAs()` / `signInToDirectoryAs()` from `tests/Pest.php`.
Use `ReceptionCall::factory()` and `PbxCallLog` attributes as `CallJournalTest` does.

**Part A**
- A1: `GET /api/yeastar/users` includes an active reception user and an active liaison. It excludes a deactivated
  reception user and a user whose only role is `counsellor`. Assert exact ids.

**Part B**
- B1 (discriminating): a service user has a call due today. A journal arrives from the receptionist's `crm_user_id`
  with `disposition=ANSWERED`, `talk_duration_sec=60`. The log is created with `user_id = receptionist`,
  `result = logged_only` and `call_id = null`. The call's `attempt_count` is unchanged, and no `CallAttempt` row
  exists. (A wrong implementation that only widens `findLiaison()` adds an attempt.)
- B2: the same journal from a liaison still adds the answered attempt. This is the existing behaviour; extend
  `CallJournalTest` only if it isn't already covered.

**Part C**
- C1: `ContactResource` `url` for a service user is `ScreenPop::getUrl(['contact' => 'person-{id}'], panel: 'app', tenant: $team)`.
- C2: as reception-only, `GET` the screen pop for `person-{id}` redirects to `Reception::getUrl(['contact' => 'person-{id}'])`.
  As a liaison, the same URL redirects to the due call's `CallResource` view. With no due call, it redirects to the
  `ServiceUserResource` view. For `company-{id}`, it redirects to `CompanyResource` view for the liaison and to Reception for reception.
  For an unknown key such as `person-999999`, reception goes to the plain Reception URL and the liaison to the panel home.
- C3 (roundtrip): `livewire(Reception::class)` mounted with `contact=person-{id}` has the same form state for `phone`
  and `routing` as filling `phone` with that person's number. Assert both against fixed values (the number and
  `ReceptionRouting::OwnLiaison`), not against each other.
- C4: the screen pop URL never contains the phone number: `expect($url)->not->toContain($person->phone_normalized)`.

**Part D** (post journals through `/api/yeastar/call-journal`, not the action, so the real entry point runs)
- D1 (asymmetric):
  - Fixtures: receptionist A saved call `R1` for number N at 10:00 and `R0` for the same N at 09:20. Receptionist B
    saved `R2` for N at 10:00.
  - A's leg is journalled with `started_at` 09:59 and `ended_at` 10:01.
  - Only `R1` gets `pbx_linked_id`. `R0` and `R2` stay null.
- D2: `R1` is for a new caller with enquiry E. After D1's journal, the log's `enquiry_id = E`, and the log is not in
  `PbxCallLog::query()->unmatched()` (use the scope that exists in `PbxCallLog`).
- D3: a liaison's leg with the same `linked_id`, `ANSWERED`, makes `R1` `Connected` and assigned to that liaison,
  with `transfer_answered_at` set. A `NO ANSWER` leg leaves it `Transferring` and unassigned.
- D4 (order): journal A's leg first, then save `R1` through `RecordReceptionCall`. `R1` is linked. Journal the
  liaison's leg first, then A's leg, then save. `R1` ends `Connected`.
- D5: `R1` is a specific-liaison call assigned to liaison X, and liaison Y's leg is journalled `ANSWERED`. The response
  is 201, and `R1` stays with X and `Transferring`.
- D6: posting the same journal twice changes nothing the second time. `pbx_linked_id` stays the same, and no second
  `AnswerReceptionCall` side effect happens (assert `transfer_answered_at` is unchanged with `travelTo()` between posts).

**Regression:** run `tests/Feature/Yeastar`, `tests/Feature/Reception`, `tests/Feature/PhoneCallsTest.php`, then ask
the user to run the full suite.

---

## 9. Finish

- `vendor/bin/pint --dirty --format agent`
- PHPStan on the changed files. Keep the project's existing baseline; add nothing to it.
- After the field test, record the `LinkedId` finding with `record-rule` (glob
  `app/{Actions/Reception,Actions/Calls}/**`).
- Never run `migrate:fresh` or reseed staging. This step adds no migrations.
