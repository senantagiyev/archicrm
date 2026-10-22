<?php

namespace App\Filament\Resources;

use App\Enums\ClientSource;
use App\Enums\ClientStatus;
use App\Enums\StaffRole;
use App\Exceptions\PortalInvitationException;
use App\Filament\Resources\ClientResource\Pages;
use App\Filament\Resources\ClientResource\RelationManagers\ClientUsersRelationManager;
use App\Filament\Resources\ClientResource\RelationManagers\ContactLogsRelationManager;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Services\Portal\InvitationService;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * Müştərilər — «Layihələr» modulunun içində (sahibkar, 2026-10-22 bənd 1).
 *
 * Ayrıca «CRM → Müştərilər» menyusu yoxdur: siyahı sol menyuda «Layihələr»in
 * alt bəndidir (`$navigationParentItem`), layihə formasında isə müştəri
 * seçiminin yanında «Yeni müştəri» / «Müştərini redaktə et» pəncərələri var
 * (`clientSelect()`). Hər iki yer EYNİ formanı (`formSchema()`) işlədir ki,
 * sahələr və validasiya bir yerdə saxlanılsın. Marşrutlar dəyişməyib.
 */
class ClientResource extends Resource
{
    protected static ?string $model = Client::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static string|\UnitEnum|null $navigationGroup = 'Layihələr';

    /** «Layihələr» bəndinin alt bəndi — layihə modulundan çıxmadan açılır. */
    protected static ?string $navigationParentItem = 'Layihələr';

    protected static ?int $navigationSort = 11;

    protected static ?string $navigationLabel = 'Müştərilər';

    protected static ?string $modelLabel = 'Müştəri';

    protected static ?string $pluralModelLabel = 'Müştərilər';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $form): Schema
    {
        return $form->schema(static::formSchema());
    }

    /**
     * Müştəri formasının sahələri. `$inline` = layihə formasındakı pəncərə:
     * portal hesabları cədvəli və əlaqə jurnalı orada yoxdur, ona görə
     * yer tutucu əvəzinə müştəri kartına keçid göstərilir.
     *
     * @return array<int, Component>
     */
    public static function formSchema(bool $inline = false): array
    {
        return [
            Section::make('Əsas məlumatlar')->columns(2)->schema([
                Forms\Components\TextInput::make('name')
                    ->label('Ad, soyad')
                    ->required()
                    ->maxLength(191),
                Forms\Components\TextInput::make('company')
                    ->label('Şirkət')
                    ->maxLength(191),
                Forms\Components\Select::make('status')
                    ->label('Status')
                    ->options(collect(ClientStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()]))
                    ->default(ClientStatus::Lead->value)
                    ->required()
                    ->native(false),
                Forms\Components\Select::make('source')
                    ->label('Müraciət mənbəyi')
                    ->options(collect(ClientSource::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()]))
                    ->native(false),
                Forms\Components\Select::make('responsible_user_id')
                    ->label('Məsul menecer')
                    ->options(fn () => User::query()
                        ->where('is_active', true)
                        ->whereIn('role', [StaffRole::Owner->value, StaffRole::ProjectManager->value])
                        ->orderBy('name')
                        ->pluck('name', 'id'))
                    ->searchable()
                    ->native(false),
                Forms\Components\DatePicker::make('first_contact_at')
                    ->label('İlk müraciət tarixi')
                    ->default(now())
                    ->native(false),
            ]),

            Section::make('Əlaqə')->columns(2)->schema([
                Forms\Components\TextInput::make('phone')
                    ->label('Telefon')
                    ->tel()
                    ->maxLength(32),
                Forms\Components\TextInput::make('email')
                    ->label('E-poçt')
                    ->email()
                    ->maxLength(191),
                Forms\Components\TextInput::make('whatsapp')
                    ->label('WhatsApp')
                    ->maxLength(32),
                Forms\Components\TextInput::make('telegram')
                    ->label('Telegram')
                    ->maxLength(64),
            ]),

            Section::make()->schema([
                Forms\Components\Textarea::make('notes')
                    ->label('Qeydlər')
                    ->rows(3)
                    ->autosize(),
            ]),

            // Portal hesabı `client_users` cədvəlindədir, müştəri sətrində deyil —
            // ona görə sahə `dehydrated(false)`-dur və `Client`-ə yazılmır;
            // yaratma/saxlama yeri onu xam vəziyyətdən oxuyub
            // `applyPortalPassword()`-ə verir.
            Section::make('Portal girişi')
                ->description('Müştəri portala iki yolla girə bilər: e-poçtuna gələn birdəfəlik linklə (həmişə) və ya şifrə ilə (burada təyin etsəniz). Şifrə yuxarıdakı e-poçt ünvanına bağlanır.')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('portal_password')
                        ->label('Portal şifrəsi (istəyə görə)')
                        ->password()
                        ->revealable()
                        ->autocomplete('new-password')
                        ->minLength(8)
                        ->maxLength(72)
                        ->dehydrated(false)
                        ->helperText('Boş qoysanız yalnız link ilə giriş qalır. Şifrə üçün e-poçt sahəsi doldurulmalıdır.')
                        // `requiredWith` əksinədir: şifrə varsa e-poçt mütləq olmalıdır,
                        // çünki hesab e-poçtla tanınır.
                        ->rule(fn (Get $get) => fn (string $attribute, mixed $value, \Closure $fail) => filled($value) && blank($get('email'))
                            ? $fail('Şifrə təyin etmək üçün müştərinin e-poçtunu doldurun.')
                            : null),
                    $inline
                        ? Forms\Components\Placeholder::make('portal_state')
                            ->label('Portal hesabları və əlaqə jurnalı')
                            ->content(fn (?Client $record) => $record?->exists
                                ? new HtmlString('<a href="'.e(static::getUrl('edit', ['record' => $record])).'" target="_blank" class="font-semibold underline">Müştəri kartında idarə olunur →</a>')
                                : 'Müştəri yaradıldıqdan sonra «Layihələr → Müştərilər» bölməsində, müştəri kartında görünəcək.')
                        : Forms\Components\Placeholder::make('portal_state')
                            ->label('Mövcud portal hesabları')
                            ->content(fn (?Client $record) => $record === null
                                ? 'Müştəri yaradıldıqdan sonra hesablar «Portal girişləri» cədvəlində görünəcək.'
                                : ($record->clientUsers()->count() > 0
                                    ? $record->clientUsers()->count().' hesab — aşağıdakı «Portal girişləri» cədvəlinə baxın.'
                                    : 'Hələ hesab yoxdur.')),
                ]),
        ];
    }

    /**
     * Layihə formasındakı müştəri seçimi: siyahıdan seçmək, yanındakı «+» ilə
     * yeni müştəri yaratmaq və qələm ilə seçilmişi redaktə etmək — layihədən
     * çıxmadan. Düymələr ClientPolicy-yə görə görünür; əməliyyatların özü də
     * hüququ yenidən yoxlayır (Livewire çağırışı birbaşa göndərilə bilər).
     */
    public static function clientSelect(): Forms\Components\Select
    {
        return Forms\Components\Select::make('client_id')
            ->label('Müştəri')
            ->relationship(
                'client',
                'name',
                // Layihənin `client()` əlaqəsi silinmiş müştərini də oxuyur (köhnə
                // layihə sahibini göstərsin deyə) — seçim siyahısına isə düşməməlidir.
                fn (Builder $query) => $query->withoutTrashed()->orderBy('name'),
            )
            ->searchable(['name', 'company', 'phone', 'email'])
            ->preload()
            ->required()
            ->native(false)
            ->helperText('Müştəri göstərilmədən layihə yaradıla bilməz. Siyahıda yoxdursa «+» ilə buradan əlavə edin.')
            ->createOptionForm(fn (): array => static::formSchema(inline: true))
            ->createOptionModalHeading('Yeni müştəri')
            ->createOptionUsing(function (array $data, Schema $schema): int {
                abort_unless(auth()->user()?->can('create', Client::class), 403);

                $client = Client::create($data);
                static::applyPortalPassword($client, (string) ($schema->getRawState()['portal_password'] ?? ''));

                Notification::make()->success()->title('Müştəri əlavə olundu')->body($client->name)->send();

                return $client->getKey();
            })
            ->createOptionAction(fn (Action $action) => $action
                ->tooltip('Yeni müştəri')
                ->modalWidth('4xl')
                ->modalSubmitActionLabel('Müştərini yarat')
                ->visible(fn (): bool => (bool) auth()->user()?->can('create', Client::class)))
            ->editOptionForm(fn (): array => static::formSchema(inline: true))
            ->editOptionModalHeading('Müştərini redaktə et')
            ->updateOptionUsing(function (array $data, Schema $schema): void {
                $client = $schema->getRecord();

                abort_unless($client instanceof Client && auth()->user()?->can('update', $client), 403);

                $client->update($data);
                static::applyPortalPassword($client, (string) ($schema->getRawState()['portal_password'] ?? ''));
            })
            ->editOptionAction(fn (Action $action, Forms\Components\Select $component) => $action
                ->tooltip('Müştərini redaktə et')
                ->modalWidth('4xl')
                ->modalSubmitActionLabel('Yadda saxla')
                ->visible(function () use ($component): bool {
                    $client = filled($component->getState()) ? $component->getSelectedRecord() : null;

                    return $client instanceof Client && (bool) auth()->user()?->can('update', $client);
                }));
    }

    /**
     * Formadakı «Portal şifrəsi»ni portal hesabına çevirir. Boşdursa heç nə olmur —
     * admin şifrəni hər saxlamada yenidən yazmaq məcburiyyətində qalmasın.
     * Müştəri özü artıq saxlanılıb; hesab açılmasa səbəb xəbərdarlıq kimi çıxır.
     */
    public static function applyPortalPassword(Client $client, string $password): void
    {
        if ($password === '') {
            return;
        }

        try {
            app(InvitationService::class)->setPassword($client, (string) $client->email, (string) $client->name, $password);

            Notification::make()
                ->success()
                ->title('Portal şifrəsi təyin edildi')
                ->body('Müştəri «'.$client->email.'» ünvanı və bu şifrə ilə portala girə bilər.')
                ->send();
        } catch (PortalInvitationException $e) {
            Notification::make()
                ->warning()
                ->title('Portal şifrəsi təyin edilmədi')
                ->body($e->getMessage())
                ->persistent()
                ->send();
        }
    }

    /**
     * Silmə: tamamlanmamış layihəsi olan müştəri silinmir (Client::booted() bunu
     * model səviyyəsində qadağan edir). Əvvəl panel bu istisnanı tutmurdu və
     * istifadəçi xəta səhifəsi görürdü — indi silmədən əvvəl aydın mesaj çıxır.
     */
    public static function configureDeleteAction(DeleteAction $action): DeleteAction
    {
        return $action
            ->requiresConfirmation()
            ->modalDescription('Müştəri silinəcək, portal girişləri bağlanacaq. Bu əməliyyat əməliyyat jurnalında qeyd olunur.')
            ->before(function (DeleteAction $action, Client $record): void {
                $live = $record->liveProjectsCount();

                if ($live === 0) {
                    return;
                }

                Notification::make()
                    ->danger()
                    ->title('Müştəri silinmədi')
                    ->body(Client::deletionBlockedMessage($live))
                    ->persistent()
                    ->send();

                $action->cancel();
            });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Ad, soyad')
                    ->searchable()
                    ->sortable()
                    ->description(fn (Client $r) => $r->company),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (ClientStatus $state) => $state->label())
                    ->color(fn (ClientStatus $state) => $state->color()),
                Tables\Columns\TextColumn::make('phone')
                    ->label('Telefon')
                    ->searchable(),
                Tables\Columns\TextColumn::make('source')
                    ->label('Mənbə')
                    ->formatStateUsing(fn (?ClientSource $state) => $state?->label())
                    ->toggleable(),
                Tables\Columns\TextColumn::make('responsible.name')
                    ->label('Məsul')
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('projects_count')
                    ->label('Layihələr')
                    ->counts('projects')
                    ->sortable(),
                Tables\Columns\TextColumn::make('first_contact_at')
                    ->label('İlk müraciət')
                    ->date('d.m.Y')
                    ->sortable()
                    ->toggleable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('responsible_user_id')
                    ->label('Məsul menecer')
                    ->options(fn () => User::orderBy('name')->pluck('name', 'id')),
                Tables\Filters\SelectFilter::make('source')
                    ->label('Mənbə')
                    ->options(collect(ClientSource::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])),
            ])
            ->actions([
                Action::make('createProject')
                    ->label('Layihə')
                    ->icon('heroicon-o-plus')
                    ->color('gray')
                    ->url(fn (Client $record): string => ProjectResource::getUrl('create', ['client' => $record->id]))
                    ->visible(fn (): bool => (bool) auth()->user()?->can('create', Project::class)),
                Actions\EditAction::make(),
                static::configureDeleteAction(DeleteAction::make()),
            ])
            ->bulkActions([]);
    }

    public static function getRelations(): array
    {
        return [
            ContactLogsRelationManager::class,
            ClientUsersRelationManager::class,
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'company', 'phone', 'email'];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListClients::route('/'),
            'create' => Pages\CreateClient::route('/create'),
            'edit' => Pages\EditClient::route('/{record}/edit'),
        ];
    }
}
