<?php

declare(strict_types=1);

use App\Filament\Pages\ApiTokens;
use App\Filament\Pages\EditProfile;
use App\Filament\Pages\LiaisonDashboard;
use App\Filament\Pages\Reception;
use App\Filament\Pages\ScreenPop;
use App\Filament\Resources\ReceptionCalls\ReceptionCallResource;
use App\Models\Role;
use App\Models\Team;
use App\Support\ReceptionPermissions;
use Filament\Facades\Filament;

beforeEach(function () {
    $this->team = Team::query()->where('name', 'Spinney Hill')->firstOrFail();
    setPermissionsTeamId($this->team->id);
    Filament::setCurrentPanel(Filament::getPanel('app'));
});

it('creates the reception role for each team and grants only TakeCalls to it', function () {
    ReceptionPermissions::ensure();

    $role = Role::query()->where('name', 'reception')->where('team_id', $this->team->id)->firstOrFail();

    expect($role->permissions->pluck('name')->all())->toBe([ReceptionPermissions::TAKE_CALLS]);
});

it('keeps reception out of every resource and page except the Reception page, the screen pop redirect and their own profile', function () {
    signInToReceptionAs($this->team, 'reception');

    $panel = Filament::getPanel('app');

    $openResources = collect($panel->getResources())
        ->filter(fn (string $resource): bool => $resource::canAccess())
        ->values()
        ->all();

    $openPages = collect($panel->getPages())
        ->reject(fn (string $page): bool => in_array($page, [Reception::class, ScreenPop::class, EditProfile::class, ApiTokens::class], true))
        ->filter(fn (string $page): bool => $page::canAccess())
        ->values()
        ->all();

    expect($openResources)->toBe([])
        ->and($openPages)->toBe([]);
});

it('lets reception open the Reception page and sends them there after login', function () {
    signInToReceptionAs($this->team, 'reception');

    $this->get(Reception::getUrl())->assertOk();

    expect(Filament::getPanel('app')->getHomeUrl())->toBe(Reception::getUrl());
});

it('opens the Reception calls list and dashboard for liaisons but not for reception', function (string $role, bool $canView) {
    signInToReceptionAs($this->team, $role);

    $response = $this->get(ReceptionCallResource::getUrl('index'));

    $canView ? $response->assertOk() : $response->assertForbidden();

    if ($canView) {
        $this->get(LiaisonDashboard::getUrl())->assertOk();
    }
})->with([
    'liaison' => ['liaison', true],
    'manager' => ['manager', true],
    'reception' => ['reception', false],
]);

it('lets managers cover reception but not liaisons', function (string $role, bool $canTakeCalls) {
    signInToReceptionAs($this->team, $role);

    expect(Reception::canAccess())->toBe($canTakeCalls);
})->with([
    'manager' => ['manager', true],
    'liaison' => ['liaison', false],
]);
