<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\SupportStatus;
use App\Filament\Resources\ServiceUsers\ServiceUserResource;
use App\Models\ServiceUser;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Service users flagged as needing support or urgent attention, with their latest flagged note. Uses the
 * service user list's access rules, so volunteer liaisons see only the people assigned to them.
 */
final class ServiceUsersNeedingSupport extends BaseWidget
{
    /** @var array<int, SupportStatus> */
    private const array FLAGGED_STATUSES = [SupportStatus::NeedsAttention, SupportStatus::UrgentAttention];

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Service Users Needing Support';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => ServiceUserResource::getEloquentQuery()
                ->whereHas('profile', fn (Builder $query): Builder => $query->whereIn('support_status', self::FLAGGED_STATUSES))
                ->with([
                    'profile',
                    'notes' => fn ($query) => $query->whereIn('notes.support_status', self::FLAGGED_STATUSES)->latest('notes.created_at'),
                ]))
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->emptyStateHeading('No service users flagged for support')
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Service User')
                    ->searchable()
                    ->sortable()
                    ->url(fn (ServiceUser $record): string => ServiceUserResource::getUrl('view', ['record' => $record])),
                Tables\Columns\TextColumn::make('profile.support_status')
                    ->label('Status')
                    ->badge()
                    ->sortable(),
                Tables\Columns\TextColumn::make('latest_support_note')
                    ->label('Recent Flagged Note')
                    ->state(fn (ServiceUser $record): string => self::latestFlaggedNote($record) ?? '-')
                    ->limit(60)
                    ->tooltip(fn (ServiceUser $record): ?string => self::latestFlaggedNote($record)),
                Tables\Columns\TextColumn::make('profile.support_flagged_at')
                    ->label('Flagged At')
                    ->dateTime()
                    ->sortable(),
            ])
            ->recordUrl(fn (ServiceUser $record): string => ServiceUserResource::getUrl('view', ['record' => $record]))
            ->headerActions([
                Action::make('view_all_service_users')
                    ->label('View all in Service Users')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->url(fn (): string => ServiceUserResource::getUrl('index', ['tableFilters' => ['needing_attention' => ['isActive' => true]]])),
            ])
            ->actions([
                Action::make('view')
                    ->label('View User')
                    ->icon('heroicon-o-eye')
                    ->url(fn (ServiceUser $record): string => ServiceUserResource::getUrl('view', ['record' => $record])),
                Action::make('resolve')
                    ->label('Mark as Resolved')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->form([
                        Textarea::make('resolution_note')
                            ->label('Resolution Details')
                            ->required(false)
                            ->maxLength(500),
                    ])
                    ->modalHeading('Resolve Support Flag')
                    ->modalDescription('Are you sure you want to mark this service user as resolved? You can optionally leave a resolution note for the audit trail.')
                    ->action(function (ServiceUser $record, array $data): void {
                        $record->profile()->update([
                            'support_status' => SupportStatus::Resolved,
                            'support_resolved_at' => now(),
                        ]);

                        $record->notes()
                            ->whereIn('support_status', [SupportStatus::NeedsAttention, SupportStatus::UrgentAttention])
                            ->update(['support_status' => SupportStatus::Resolved]);

                        if (! empty($data['resolution_note'])) {
                            $record->notes()->create([
                                'title' => 'Support Flag Resolved',
                                'body' => strip_tags($data['resolution_note']),
                                'support_status' => SupportStatus::Resolved,
                            ]);
                        }
                    }),
            ]);
    }

    private static function latestFlaggedNote(ServiceUser $record): ?string
    {
        $note = $record->notes->first();

        return $note ? strip_tags((string) $note->body) : null;
    }

    public static function canView(): bool
    {
        return auth()->user()?->can('viewAny', ServiceUser::class) ?? false;
    }
}
