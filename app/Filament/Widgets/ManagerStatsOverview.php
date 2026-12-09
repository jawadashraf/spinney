<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\EnquiryCallType;
use App\Enums\EnquiryStatus;
use App\Enums\ReceptionCallStatus;
use App\Enums\SupportStatus;
use App\Filament\Resources\Calls\CallResource;
use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Filament\Resources\ReceptionCalls\ReceptionCallResource;
use App\Filament\Resources\ServiceUsers\ServiceUserResource;
use App\Models\Enquiry;
use App\Models\ServiceUser;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * The top of the Manager Dashboard: risks and backlogs that need a manager's attention now.
 * Each figure turns red or amber when it is above zero and links to the list behind it.
 */
final class ManagerStatsOverview extends BaseWidget
{
    protected static bool $isDiscovered = false;

    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '60s';

    protected ?string $heading = 'Needs attention now';

    /**
     * @return array<int, Stat>
     */
    protected function getStats(): array
    {
        $needingSupport = ServiceUser::query()
            ->whereHas('profile', fn ($query) => $query->whereIn('support_status', [
                SupportStatus::NeedsAttention,
                SupportStatus::UrgentAttention,
            ]))
            ->count();

        $unresolvedEnquiries = fn () => Enquiry::query()->whereNotIn('status', [EnquiryStatus::CLOSED, EnquiryStatus::CONVERTED]);

        $safeguarding = $unresolvedEnquiries()->where('safeguarding_flags', true)->count();
        $emergencies = $unresolvedEnquiries()->where('call_type', EnquiryCallType::EMERGENCY)->count();
        $overdueCalls = CallResource::getEloquentQuery()->overdue()->count();

        $stats = [
            Stat::make('Service users needing support', (string) $needingSupport)
                ->description('Flagged as needing or urgent attention')
                ->descriptionIcon('heroicon-o-exclamation-triangle')
                ->color($needingSupport > 0 ? 'danger' : 'success')
                ->url(fn (): string => ServiceUserResource::getUrl('index', ['tableFilters' => ['needing_attention' => ['isActive' => true]]])),

            Stat::make('Safeguarding concerns', (string) $safeguarding)
                ->description('Open enquiries flagged for safeguarding')
                ->descriptionIcon('heroicon-o-shield-exclamation')
                ->color($safeguarding > 0 ? 'danger' : 'success')
                ->url(fn (): string => EnquiryResource::getUrl('index', ['tableFilters' => ['safeguarding_flags' => ['value' => true]]])),

            Stat::make('Emergency enquiries', (string) $emergencies)
                ->description('Emergency responses not yet closed')
                ->descriptionIcon('heroicon-o-bell-alert')
                ->color($emergencies > 0 ? 'danger' : 'success')
                ->url(fn (): string => EnquiryResource::getUrl('index', ['tableFilters' => ['call_type' => ['value' => EnquiryCallType::EMERGENCY->value]]])),

            Stat::make('Overdue calls', (string) $overdueCalls)
                ->description('Check-in calls past their due time, all liaisons')
                ->descriptionIcon('heroicon-o-clock')
                ->color($overdueCalls > 0 ? 'warning' : 'success')
                ->url(fn (): string => CallResource::getUrl('index', ['activeTab' => 'overdue'])),
        ];

        if (ReceptionCallResource::canViewAny()) {
            $callBacks = ReceptionCallResource::getEloquentQuery()
                ->where('status', ReceptionCallStatus::CallBack)
                ->count();

            $stats[] = Stat::make('Callers waiting for a call back', (string) $callBacks)
                ->description('Passed on by reception, not yet rung back')
                ->descriptionIcon('heroicon-o-phone-arrow-up-right')
                ->color($callBacks > 0 ? 'warning' : 'success')
                ->url(fn (): string => ReceptionCallResource::getUrl('index', ['activeTab' => 'call_back']));
        }

        return $stats;
    }
}
