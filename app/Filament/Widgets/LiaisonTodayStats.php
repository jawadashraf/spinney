<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\EnquiryStatus;
use App\Enums\ReceptionCallStatus;
use App\Filament\Resources\Calls\CallResource;
use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Filament\Resources\PhoneCalls\PhoneCallResource;
use App\Filament\Resources\ReceptionCalls\ReceptionCallResource;
use App\Models\Call;
use App\Models\Enquiry;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * The top of the Liaison Dashboard: what is waiting for the signed-in liaison today. Each figure follows the
 * same access rules as the list it links to, so a liaison counts only their own calls.
 */
final class LiaisonTodayStats extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = '60s';

    protected ?string $heading = 'My day';

    /**
     * @return array<int, Stat>
     */
    protected function getStats(): array
    {
        $dueToday = CallResource::getEloquentQuery()->dueToday()->count();
        $overdue = CallResource::getEloquentQuery()->overdue()->count();

        $stats = [
            Stat::make('Calls due today', (string) $dueToday)
                ->description('Still to make today')
                ->descriptionIcon('heroicon-o-calendar')
                ->color($dueToday > 0 ? 'info' : 'gray')
                ->url(fn (): string => CallResource::getUrl('index', ['activeTab' => 'today'])),
            Stat::make('Overdue calls', (string) $overdue)
                ->description($overdue > 0 ? 'Past their due time' : 'All caught up')
                ->descriptionIcon('heroicon-o-exclamation-triangle')
                ->color($overdue > 0 ? 'danger' : 'success')
                ->url(fn (): string => CallResource::getUrl('index', ['activeTab' => 'overdue'])),
        ];

        if (ReceptionCallResource::canViewAny()) {
            $callBacks = ReceptionCallResource::getEloquentQuery()
                ->where('status', ReceptionCallStatus::CallBack)
                ->count();

            $stats[] = Stat::make('Callers to ring back', (string) $callBacks)
                ->description('Passed on by reception')
                ->descriptionIcon('heroicon-o-phone-arrow-up-right')
                ->color($callBacks > 0 ? 'warning' : 'gray')
                ->url(fn (): string => ReceptionCallResource::getUrl('index', ['activeTab' => 'call_back']));
        }

        if (PhoneCallResource::canViewAny()) {
            $needingNotes = PhoneCallResource::getEloquentQuery()->needingNotes()->count();

            $stats[] = Stat::make('Phone calls needing notes', (string) $needingNotes)
                ->description('Answered calls with no notes yet')
                ->descriptionIcon('heroicon-o-pencil-square')
                ->color($needingNotes > 0 ? 'warning' : 'gray')
                ->url(fn (): string => PhoneCallResource::getUrl('index', ['tableFilters' => ['needs_notes' => ['isActive' => true]]]));
        }

        if (auth()->user()?->can('ViewAny:Enquiry')) {
            $openEnquiries = Enquiry::query()->where('status', EnquiryStatus::OPEN)->count();

            $stats[] = Stat::make('Open enquiries', (string) $openEnquiries)
                ->description('Not yet picked up')
                ->descriptionIcon('heroicon-o-inbox-arrow-down')
                ->color($openEnquiries > 0 ? 'info' : 'gray')
                ->url(fn (): string => EnquiryResource::getUrl('index', ['tableFilters' => ['status' => ['value' => EnquiryStatus::OPEN->value]]]));
        }

        return $stats;
    }

    public static function canView(): bool
    {
        return auth()->user()?->can('viewAny', Call::class) ?? false;
    }
}
