<?php

declare(strict_types=1);

namespace App\Filament\Resources\ReceptionCalls\Pages;

use App\Enums\ReceptionCallStatus;
use App\Filament\Concerns\SyncsPermissionTeamId;
use App\Filament\Resources\ReceptionCalls\ReceptionCallResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

final class ListReceptionCalls extends ListRecords
{
    use SyncsPermissionTeamId;

    protected static string $resource = ReceptionCallResource::class;

    public function getTabs(): array
    {
        return [
            'open' => Tab::make('Open')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', '!=', ReceptionCallStatus::Closed))
                ->badge(fn (): int => ReceptionCallResource::getEloquentQuery()->open()->count())
                ->deferBadge(),
            'call_back' => Tab::make('Call back needed')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', ReceptionCallStatus::CallBack))
                ->badgeColor('warning')
                ->badge(fn (): int => ReceptionCallResource::getEloquentQuery()->where('status', ReceptionCallStatus::CallBack)->count())
                ->deferBadge(),
            'all' => Tab::make('All'),
        ];
    }
}
