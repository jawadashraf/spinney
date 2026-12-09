<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\ReceptionCallStatus;
use App\Filament\Resources\ReceptionCalls\ReceptionCallResource;
use App\Models\ReceptionCall;
use Filament\Actions\Action;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Callers reception could not put through, waiting for a liaison to ring them back. Shown on the Liaison
 * Dashboard until the liaison marks the call done.
 */
final class ReceptionCallBacksWidget extends TableWidget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return ReceptionCallResource::canViewAny();
    }

    public function getHeading(): string
    {
        return 'Reception call-backs';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => ReceptionCallResource::getEloquentQuery()
                ->where('status', ReceptionCallStatus::CallBack)
                ->oldest())
            ->paginated([5, 10])
            ->defaultPaginationPageOption(5)
            ->emptyStateHeading('No callers waiting for a call back')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Called')
                    ->since()
                    ->dateTimeTooltip('d M Y, H:i', 'Europe/London'),
                TextColumn::make('caller')
                    ->state(fn (ReceptionCall $record): string => $record->callerLabel())
                    ->description(fn (ReceptionCall $record): ?string => $record->phone),
                IconColumn::make('is_urgent')
                    ->label('Urgent')
                    ->boolean()
                    ->trueColor('danger')
                    ->falseIcon(null),
                TextColumn::make('reason')
                    ->limit(60)
                    ->wrap(),
                TextColumn::make('assignedUser.name')
                    ->label('Liaison'),
            ])
            ->headerActions([
                Action::make('viewAll')
                    ->label('All reception calls')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->url(fn (): string => ReceptionCallResource::getUrl('index', ['activeTab' => 'call_back'])),
            ]);
    }
}
