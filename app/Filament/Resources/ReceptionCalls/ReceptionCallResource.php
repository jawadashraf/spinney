<?php

declare(strict_types=1);

namespace App\Filament\Resources\ReceptionCalls;

use App\Actions\Reception\AnswerReceptionCall;
use App\Actions\Reception\CloseReceptionCall;
use App\Enums\ReceptionCallStatus;
use App\Enums\ReceptionRouting;
use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Filament\Resources\ReceptionCalls\Pages\ListReceptionCalls;
use App\Filament\Resources\ServiceUsers\ServiceUserResource;
use App\Models\ReceptionCall;
use App\Models\User;
use App\Support\ReceptionPermissions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Calls reception passed on: a liaison sees the calls sent to them and the calls sent to any free liaison that
 * nobody has taken; managers and admins see them all. Read-only apart from taking and closing a call.
 */
final class ReceptionCallResource extends Resource
{
    protected static ?string $model = ReceptionCall::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoneArrowDownLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Liaison';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Reception calls';

    protected static ?string $modelLabel = 'reception call';

    public static function canViewAny(): bool
    {
        return auth()->user()?->can(ReceptionPermissions::VIEW_RECEPTION_CALLS) ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /**
     * @return Builder<ReceptionCall>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<ReceptionCall> $query */
        $query = parent::getEloquentQuery();

        return $query
            ->with(['person', 'company', 'assignedUser', 'receivedBy', 'enquiry'])
            ->visibleTo(self::currentUser());
    }

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();

        if (! $user instanceof User || ! self::canViewAny()) {
            return null;
        }

        $count = ReceptionCall::query()
            ->visibleTo($user)
            ->whereIn('status', [ReceptionCallStatus::Transferring, ReceptionCallStatus::CallBack])
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Received')
                    ->dateTime('d M, H:i')
                    ->timezone('Europe/London')
                    ->description(fn (ReceptionCall $record): string => $record->created_at->diffForHumans())
                    ->sortable(),
                TextColumn::make('caller')
                    ->state(fn (ReceptionCall $record): string => $record->callerLabel())
                    ->description(fn (ReceptionCall $record): ?string => $record->isFromServiceUser() ? 'Service user' : $record->phone),
                IconColumn::make('is_urgent')
                    ->label('Urgent')
                    ->boolean()
                    ->trueIcon(Heroicon::OutlinedExclamationTriangle)
                    ->trueColor('danger')
                    ->falseIcon(null),
                TextColumn::make('category')
                    ->badge(),
                TextColumn::make('reason')
                    ->limit(80)
                    ->tooltip(fn (ReceptionCall $record): string => $record->reason)
                    ->wrap(),
                TextColumn::make('assignedUser.name')
                    ->label('Liaison')
                    ->placeholder(ReceptionRouting::AnyLiaison->getLabel()),
                TextColumn::make('receivedBy.name')
                    ->label('Taken by')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')
                    ->badge(),
            ])
            ->recordActions([
                Action::make('take')
                    ->label("I'll take it")
                    ->icon(Heroicon::OutlinedHandRaised)
                    ->color('success')
                    ->visible(fn (ReceptionCall $record): bool => $record->assigned_user_id === null && $record->status->isOpen())
                    ->action(fn (ReceptionCall $record) => self::refuseIfTaken(fn () => app(AnswerReceptionCall::class)->handle($record, self::currentUser()))),
                Action::make('openRecord')
                    ->label(fn (ReceptionCall $record): string => $record->isFromServiceUser() ? 'Service user' : 'Enquiry')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->color('gray')
                    ->url(fn (ReceptionCall $record): ?string => self::recordUrl($record))
                    ->visible(fn (ReceptionCall $record): bool => self::recordUrl($record) !== null),
                Action::make('close')
                    ->label('Mark done')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->requiresConfirmation()
                    ->visible(fn (ReceptionCall $record): bool => $record->status->isOpen())
                    ->action(fn (ReceptionCall $record) => self::refuseIfTaken(fn () => app(CloseReceptionCall::class)->handle($record, self::currentUser()))),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReceptionCalls::route('/'),
        ];
    }

    /**
     * The service user's record, or the new caller's enquiry, when the viewer may open it.
     */
    private static function recordUrl(ReceptionCall $record): ?string
    {
        $user = self::currentUser();

        if ($record->isFromServiceUser()) {
            return $user->can('view', $record->person) ? ServiceUserResource::getUrl('view', ['record' => $record->people_id]) : null;
        }

        return $record->enquiry !== null && $user->can('view', $record->enquiry)
            ? EnquiryResource::getUrl('view', ['record' => $record->enquiry_id])
            : null;
    }

    /**
     * Another liaison may have taken the call since this list loaded: say so instead of failing silently.
     *
     * @param  callable(): mixed  $handle
     */
    public static function refuseIfTaken(callable $handle): void
    {
        try {
            $handle();
        } catch (ValidationException $exception) {
            Notification::make()
                ->title(collect($exception->errors())->flatten()->first())
                ->warning()
                ->send();
        }
    }

    private static function currentUser(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
