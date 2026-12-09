<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Actions\Reception\AnswerReceptionCall;
use App\Actions\Reception\RecordReceptionCall;
use App\Actions\Reception\RequestReceptionCallBack;
use App\Enums\EnquiryCategory;
use App\Enums\ReceptionCallStatus;
use App\Enums\ReceptionRouting;
use App\Filament\Resources\ReceptionCalls\ReceptionCallResource;
use App\Models\Company;
use App\Models\People;
use App\Models\ReceptionCall;
use App\Models\Team;
use App\Models\User;
use App\Support\PhoneContacts;
use App\Support\PhoneNumber;
use App\Support\ReceptionDirectory;
use App\Support\ReceptionPermissions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Where reception takes a caller's basic details and sends the call to a liaison. Reception sees who is calling
 * (and whether they are a service user) but nothing from their records; the transfer itself happens in Linkus.
 *
 * @property-read Schema $form
 */
final class Reception extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoneArrowDownLeft;

    protected static ?string $navigationLabel = 'Reception';

    protected static ?int $navigationSort = -10;

    protected static ?string $slug = 'reception';

    protected static ?string $title = 'Reception';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can(ReceptionPermissions::TAKE_CALLS) ?? false;
    }

    /**
     * The screen pop arrives with ?contact=person-12 (never a number in the URL); ?phone= still works for links
     * typed by hand. A known contact wins over a typed number.
     */
    public function mount(): void
    {
        $contactKey = request()->query('contact');
        $contact = is_string($contactKey) ? PhoneContacts::find($this->team(), $contactKey) : null;
        $phone = $contact !== null ? ($contact->phone ?? $contact->phone_normalized) : request()->query('phone');

        $this->resetForm(is_string($phone) ? $phone : '');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Caller')
                    ->columns(2)
                    ->schema([
                        TextInput::make('phone')
                            ->label("Caller's number")
                            ->tel()
                            ->maxLength(50)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (): mixed => $this->data['routing'] = $this->defaultRouting()),
                        TextInput::make('caller_name')
                            ->label("Caller's name")
                            ->maxLength(255)
                            ->visible(fn (): bool => $this->caller() === null),
                        Callout::make(fn (): string => ReceptionDirectory::describe($this->caller()))
                            ->description(fn (): ?string => $this->callerLiaisonLine())
                            ->status(fn (): string => $this->caller() instanceof People && $this->caller()->is_service_user ? 'info' : 'warning')
                            ->visible(fn (Get $get): bool => PhoneNumber::normalize($get('phone')) !== null)
                            ->columnSpanFull(),
                    ]),
                Section::make('Reason for calling')
                    ->columns(2)
                    ->schema([
                        Select::make('category')
                            ->options(EnquiryCategory::class)
                            ->required(),
                        Toggle::make('is_urgent')
                            ->label('Urgent – needs attention now')
                            ->helperText('Alerts managers straight away, as well as the liaison.')
                            ->inline(false),
                        Textarea::make('reason')
                            ->label('What is the call about?')
                            ->required()
                            ->maxLength(1000)
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
                Section::make('Transfer to')
                    ->schema([
                        ToggleButtons::make('routing')
                            ->hiddenLabel()
                            ->options(fn (): array => $this->routingOptions())
                            ->inline()
                            ->required()
                            ->live(),
                        Select::make('assigned_user_id')
                            ->label('Liaison')
                            ->options(fn (): array => ReceptionDirectory::liaisonOptions()->all())
                            ->searchable()
                            ->required(fn (Get $get): bool => $get('routing') === ReceptionRouting::SpecificLiaison->value)
                            ->visible(fn (Get $get): bool => $get('routing') === ReceptionRouting::SpecificLiaison->value),
                    ]),
            ])
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label('Save and transfer')
                            ->icon(Heroicon::OutlinedArrowRightCircle)
                            ->submit('save'),
                    ])->key('form-actions'),
                ]),
            Section::make("Today's calls")
                ->schema([EmbeddedTable::make()]),
        ]);
    }

    public function save(): void
    {
        /** @var array{phone?: string|null, caller_name?: string|null, category: string, reason: string, is_urgent?: bool|null, routing: string, assigned_user_id?: int|string|null} $data */
        $data = $this->form->getState();

        try {
            $call = app(RecordReceptionCall::class)->handle($this->team(), $this->authUser(), $data);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(
                collect($exception->errors())->mapWithKeys(fn (array $messages, string $key): array => ['data.'.$key => $messages])->all(),
            );
        }

        Notification::make()
            ->title('Saved. Now transfer the call in Linkus.')
            ->body($this->transferInstruction($call))
            ->success()
            ->persistent()
            ->send();

        $this->resetForm();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => ReceptionCall::query()
                ->with(['person', 'company', 'assignedUser'])
                ->where('team_id', $this->team()->id)
                ->where('received_by_id', $this->authUser()->id)
                ->where('created_at', '>=', Carbon::now('Europe/London')->startOfDay()->utc()))
            ->defaultSort('created_at', 'desc')
            ->paginated([10, 25])
            ->emptyStateHeading('No calls taken today')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Time')
                    ->time('H:i')
                    ->timezone('Europe/London'),
                TextColumn::make('caller')
                    ->state(fn (ReceptionCall $record): string => $record->callerLabel())
                    ->description(fn (ReceptionCall $record): ?string => $record->isFromServiceUser() ? 'Service user' : null),
                TextColumn::make('category')
                    ->badge(),
                IconColumn::make('is_urgent')
                    ->label('Urgent')
                    ->boolean()
                    ->trueIcon(Heroicon::OutlinedExclamationTriangle)
                    ->trueColor('danger')
                    ->falseIcon(null),
                TextColumn::make('routed_to')
                    ->label('Sent to')
                    ->state(fn (ReceptionCall $record): string => $record->assignedUser !== null
                        ? ReceptionDirectory::liaisonLabel($record->assignedUser)
                        : ReceptionRouting::AnyLiaison->getLabel()),
                TextColumn::make('status')
                    ->badge(),
            ])
            ->recordActions([
                Action::make('answered')
                    ->label('Liaison answered')
                    ->icon(Heroicon::OutlinedPhone)
                    ->color('success')
                    ->visible(fn (ReceptionCall $record): bool => $record->status === ReceptionCallStatus::Transferring)
                    ->schema(fn (ReceptionCall $record): array => $record->assigned_user_id === null ? [
                        Select::make('liaison_id')
                            ->label('Who answered?')
                            ->options(fn (): array => ReceptionDirectory::liaisonOptions()->all())
                            ->required(),
                    ] : [])
                    ->action(function (ReceptionCall $record, array $data): void {
                        $liaison = $this->liaisonOrAssignee($record, $data['liaison_id'] ?? null);

                        if ($liaison instanceof User) {
                            ReceptionCallResource::refuseIfTaken(fn () => app(AnswerReceptionCall::class)->handle($record, $liaison));
                        }
                    }),
                Action::make('callBack')
                    ->label('No answer – call back')
                    ->icon(Heroicon::OutlinedPhoneArrowUpRight)
                    ->color('warning')
                    ->visible(fn (ReceptionCall $record): bool => $record->status === ReceptionCallStatus::Transferring)
                    ->schema(fn (ReceptionCall $record): array => $record->assigned_user_id === null ? [
                        Select::make('liaison_id')
                            ->label('Liaison to ring them back')
                            ->options(fn (): array => ReceptionDirectory::liaisonOptions()->all())
                            ->required(),
                    ] : [])
                    ->action(function (ReceptionCall $record, array $data): void {
                        $liaison = $record->assigned_user_id === null ? $this->liaisonOrAssignee($record, $data['liaison_id'] ?? null) : null;

                        ReceptionCallResource::refuseIfTaken(fn () => app(RequestReceptionCallBack::class)->handle($record, $liaison));
                    }),
            ]);
    }

    private function caller(): People|Company|null
    {
        return ReceptionDirectory::identify($this->team(), $this->data['phone'] ?? null);
    }

    private function callerLiaison(): ?User
    {
        $caller = $this->caller();

        return $caller instanceof People ? ReceptionDirectory::liaisonFor($caller) : null;
    }

    private function callerLiaisonLine(): ?string
    {
        $caller = $this->caller();

        if (! $caller instanceof People || ! $caller->is_service_user) {
            return null;
        }

        $liaison = $this->callerLiaison();

        return $liaison !== null
            ? 'Their liaison: '.ReceptionDirectory::liaisonLabel($liaison)
            : 'No liaison assigned. Send the call to a liaison or any free liaison.';
    }

    /**
     * @return array<string, string>
     */
    private function routingOptions(): array
    {
        $liaison = $this->callerLiaison();
        $ringGroup = ReceptionDirectory::ringGroup();

        return array_filter([
            ReceptionRouting::OwnLiaison->value => $liaison !== null ? 'Their liaison: '.$liaison->name : null,
            ReceptionRouting::SpecificLiaison->value => ReceptionRouting::SpecificLiaison->getLabel(),
            ReceptionRouting::AnyLiaison->value => ReceptionRouting::AnyLiaison->getLabel().($ringGroup !== null ? ' (ring group '.$ringGroup.')' : ''),
        ]);
    }

    private function defaultRouting(): string
    {
        return $this->callerLiaison() !== null ? ReceptionRouting::OwnLiaison->value : ReceptionRouting::SpecificLiaison->value;
    }

    private function resetForm(string $phone = ''): void
    {
        $this->data = ['phone' => $phone];
        $this->form->fill([
            'phone' => $phone,
            'is_urgent' => false,
            'routing' => $this->defaultRouting(),
        ]);
    }

    private function transferInstruction(ReceptionCall $call): string
    {
        $liaison = $call->assignedUser;

        if ($liaison !== null) {
            return filled($liaison->phone_extension)
                ? "Transfer to {$liaison->name} on extension {$liaison->phone_extension}."
                : "Transfer to {$liaison->name}. Their extension isn't set in Spinney yet.";
        }

        $ringGroup = ReceptionDirectory::ringGroup();

        return $ringGroup !== null
            ? "Transfer to the liaison ring group on {$ringGroup}."
            : 'Transfer to any free liaison.';
    }

    private function liaisonOrAssignee(ReceptionCall $record, mixed $liaisonId): ?User
    {
        if (is_numeric($liaisonId)) {
            return ReceptionDirectory::liaisons()->whereKey((int) $liaisonId)->first();
        }

        return $record->assignedUser;
    }

    private function team(): Team
    {
        /** @var Team $team */
        $team = Filament::getTenant();

        return $team;
    }

    private function authUser(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
