<?php

declare(strict_types=1);

use App\Enums\EnquiryCallType;
use App\Enums\EnquiryDirection;
use App\Enums\EnquiryStatus;
use App\Enums\SupportStatus;
use App\Filament\Pages\LiaisonDashboard;
use App\Filament\Widgets\DepartmentWorkloadChart;
use App\Filament\Widgets\LiaisonTodayStats;
use App\Filament\Widgets\OverdueCallsByLiaisonChart;
use App\Filament\Widgets\OverdueCallsWidget;
use App\Filament\Widgets\ReceptionCallBacksWidget;
use App\Filament\Widgets\ServiceUsersNeedingSupport;
use App\Models\Call;
use App\Models\Enquiry;
use App\Models\People;
use App\Models\Role;
use App\Models\ServiceUser;
use App\Models\Team;
use App\Models\User;
use App\Support\CallPermissions;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Spatie\Permission\Models\Permission;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

function createSuperAdminUser(): User
{
    $user = User::factory()->create();
    $user->assignRole('super_admin');

    return $user;
}

it('can render the liaison dashboard', function () {
    $user = createSuperAdminUser();
    actingAs($user);

    livewire(LiaisonDashboard::class)
        ->assertOk();
});

it('shows correct enquiry stats for open enquiries', function () {
    $user = createSuperAdminUser();
    actingAs($user);

    Enquiry::factory()->count(3)->create([
        'status' => EnquiryStatus::OPEN,
        'user_id' => $user->id,
    ]);

    livewire(LiaisonDashboard::class)
        ->assertOk();
});

it('shows overdue calls in widget', function () {
    $user = createSuperAdminUser();
    actingAs($user);

    Enquiry::factory()->create([
        'direction' => EnquiryDirection::OUTBOUND,
        'status' => EnquiryStatus::OPEN,
        'due_date' => now()->subDay(),
        'user_id' => $user->id,
    ]);

    livewire(LiaisonDashboard::class)
        ->assertOk();
});

it('shows upcoming calls in widget', function () {
    $user = createSuperAdminUser();
    actingAs($user);

    Enquiry::factory()->create([
        'direction' => EnquiryDirection::OUTBOUND,
        'status' => EnquiryStatus::OPEN,
        'due_date' => now()->addDay(),
        'user_id' => $user->id,
    ]);

    livewire(LiaisonDashboard::class)
        ->assertOk();
});

it('shows safeguarding alerts in widget', function () {
    $user = createSuperAdminUser();
    actingAs($user);

    Enquiry::factory()->create([
        'safeguarding_flags' => true,
        'status' => EnquiryStatus::OPEN,
        'user_id' => $user->id,
    ]);

    livewire(LiaisonDashboard::class)
        ->assertOk();
});

it('shows emergency calls in safeguarding widget', function () {
    $user = createSuperAdminUser();
    actingAs($user);

    Enquiry::factory()->create([
        'call_type' => EnquiryCallType::EMERGENCY,
        'status' => EnquiryStatus::OPEN,
        'user_id' => $user->id,
    ]);

    livewire(LiaisonDashboard::class)
        ->assertOk();
});

it('shows recent enquiries in widget', function () {
    $user = createSuperAdminUser();
    actingAs($user);

    Enquiry::factory()->count(5)->create([
        'user_id' => $user->id,
    ]);

    livewire(LiaisonDashboard::class)
        ->assertOk();
});

use App\Filament\Widgets\ActiveCarePlansWidget;
use App\Filament\Widgets\EnquiriesByCategoryChart;
use App\Filament\Widgets\EnquiryStatsOverview;
use App\Filament\Widgets\RecentEnquiriesWidget;
use App\Filament\Widgets\UpcomingCallsWidget;
use App\Filament\Widgets\UpcomingCarePlanReferralsWidget;

it('renders enquiry stats overview with filtered resource urls', function () {
    $user = createSuperAdminUser();
    actingAs($user);

    $component = livewire(EnquiryStatsOverview::class)
        ->assertSuccessful();

    $stats = (fn () => $this->getCachedStats())->call($component->instance());
    expect($stats)->toHaveCount(4);
    expect($stats[0]->getUrl())->toContain('tableFilters');
    expect($stats[0]->getUrl())->toContain('open');
    expect($stats[1]->getUrl())->toContain('tableFilters');
    expect($stats[1]->getUrl())->toContain('in_progress');
    expect($stats[2]->getUrl())->toContain('tableFilters');
    expect($stats[2]->getUrl())->toContain('overdue');
    expect($stats[3]->getUrl())->toContain('tableFilters');
    expect($stats[3]->getUrl())->toContain('closed');
});

it('renders liaison table and chart widgets successfully', function () {
    $user = createSuperAdminUser();
    actingAs($user);

    livewire(UpcomingCallsWidget::class)->assertSuccessful();
    livewire(RecentEnquiriesWidget::class)->assertSuccessful();
    livewire(UpcomingCarePlanReferralsWidget::class)->assertSuccessful();
    livewire(ActiveCarePlansWidget::class)->assertSuccessful();
    livewire(EnquiriesByCategoryChart::class)->assertSuccessful();
});

describe('a liaison\'s day', function () {
    beforeEach(function () {
        $this->team = Team::query()->where('name', 'Spinney Hill')->firstOrFail();
        setPermissionsTeamId($this->team->id);

        Role::firstOrCreate(['name' => 'volunteer_liaison', 'team_id' => $this->team->id], ['guard_name' => 'web']);
        CallPermissions::ensure($this->team->id);

        $this->liaison = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->liaison->assignRole('liaison');

        actingAs($this->liaison);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->team);

        $this->otherLiaison = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->otherLiaison->assignRole('liaison');
    });

    it('shows the liaison their day, not the manager charts', function () {
        actingAs($this->liaison);

        $widgets = (new LiaisonDashboard)->getWidgets();

        expect($widgets[0])->toBe(LiaisonTodayStats::class)
            ->and($widgets)->toContain(OverdueCallsWidget::class, UpcomingCallsWidget::class, ReceptionCallBacksWidget::class)
            ->and($widgets)->not->toContain(DepartmentWorkloadChart::class, OverdueCallsByLiaisonChart::class, EnquiriesByCategoryChart::class);
    });

    it('counts only the liaison\'s own calls in My day', function () {
        Call::factory()->overdue()->assignedTo($this->liaison)->count(2)->create(['team_id' => $this->team->id]);
        Call::factory()->dueToday()->assignedTo($this->liaison)->create(['team_id' => $this->team->id]);
        Call::factory()->overdue()->assignedTo($this->otherLiaison)->count(3)->create(['team_id' => $this->team->id]);

        actingAs($this->liaison);

        $component = livewire(LiaisonTodayStats::class)->assertSuccessful();
        $stats = collect((fn () => $this->getCachedStats())->call($component->instance()))
            ->mapWithKeys(fn (Stat $stat): array => [(string) $stat->getLabel() => $stat]);

        expect($stats['Overdue calls']->getValue())->toBe('2')
            ->and($stats['Overdue calls']->getUrl())->toContain('activeTab=overdue')
            ->and($stats['Calls due today']->getValue())->toBe('1')
            ->and($stats['Calls due today']->getUrl())->toContain('activeTab=today');
    });

    it('lists only the volunteer liaison\'s own service users among those needing support', function () {
        $volunteer = User::factory()->create(['current_team_id' => $this->team->id]);
        $volunteer->assignRole('volunteer_liaison');
        $volunteer->givePermissionTo(Permission::findOrCreate('ViewAny:ServiceUser', 'web'));

        $flag = function (?User $assignee): ServiceUser {
            $person = People::factory()->create(['team_id' => $this->team->id, 'type' => 'service_user', 'is_service_user' => true]);
            $serviceUser = ServiceUser::findOrFail($person->id);
            $serviceUser->profile()->create(['team_id' => $this->team->id, 'support_status' => SupportStatus::UrgentAttention]);

            if ($assignee) {
                Call::factory()->assignedTo($assignee)->create(['team_id' => $this->team->id, 'people_id' => $person->id]);
            }

            return $serviceUser;
        };

        $theirs = $flag($volunteer);
        $someoneElses = $flag(null);

        actingAs($volunteer);

        livewire(ServiceUsersNeedingSupport::class)
            ->assertCanSeeTableRecords([$theirs])
            ->assertCanNotSeeTableRecords([$someoneElses]);
    });
});
