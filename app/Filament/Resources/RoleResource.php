<?php

namespace App\Filament\Resources;

use App\Enums\AccessLevel;
use App\Enums\Domain;
use App\Filament\Resources\RoleResource\Pages;
use App\Models\Role;
use App\Support\AccessMatrix;
use Closure;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RoleResource extends Resource
{
    protected static ?string $model = Role::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-key';

    protected static string|\UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?int $navigationSort = 70;

    protected static ?string $navigationLabel = 'Rollar';

    protected static ?string $modelLabel = 'Rol';

    protected static ?string $pluralModelLabel = 'Rollar';

    protected static ?string $recordTitleAttribute = 'name';

    /**
     * Governance surface, gated on the matrix rather than the raw role column —
     * otherwise the role constructor cannot govern access to itself. Only the
     * owner holds OwnerDashboard = Tam in the built-in matrix, so the six
     * standard roles behave exactly as before.
     */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && AccessMatrix::allows($user, Domain::OwnerDashboard, AccessLevel::Full);
    }

    /** AZ labels for the access domains (TZ §5.4). */
    private static function domainLabels(): array
    {
        return [
            Domain::Clients->value => 'Müştərilər',
            Domain::Projects->value => 'Layihələr',
            Domain::Brief->value => 'Brif',
            Domain::StagesTasks->value => 'Mərhələ / Tapşırıq',
            Domain::FilesDocuments->value => 'Fayllar / Sənədlər',
            Domain::Budget->value => 'Smeta / Büdcə',
            Domain::Procurement->value => 'Komplektasiya',
            Domain::Payments->value => 'Ödənişlər',
            Domain::OwnerDashboard->value => 'Rəhbər paneli',
            Domain::Analytics->value => 'Analitika',
        ];
    }

    public static function form(Schema $form): Schema
    {
        $levelOptions = [0 => 'Yoxdur', 1 => 'Baxış', 2 => 'Redaktə', 3 => 'Tam'];

        $matrix = [];
        foreach (self::domainLabels() as $domain => $label) {
            $matrix[] = Forms\Components\Select::make("levels.{$domain}")
                ->label($label)
                ->options($levelOptions)
                ->default(0)
                ->required()
                ->native(false);
        }

        return $form->schema([
            Section::make('Rol')->columns(2)->schema([
                // Texniki açar (`key`) formada YOXDUR (sahibkar, 2026-10-22: «xüsusi /
                // sistem rolu» fərqi olmasın). Yeni rolda addan yaranır
                // (`CreateRole`), mövcud rolda dəyişmir — əsas rolların açarı
                // `StaffRole` enum-una bağlıdır və dəyişsə, kod rolu itirər.
                Forms\Components\TextInput::make('name')
                    ->label('Ad')
                    ->required()
                    ->maxLength(120)
                    // Komanda formasında rol adla seçilir — eyni adlı iki rol
                    // seçimi mənasız edərdi.
                    ->rule(fn (?Role $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        $taken = Role::query()
                            ->where('name', trim((string) $value))
                            ->when($record, fn (Builder $query) => $query->whereKeyNot($record->getKey()))
                            ->exists();

                        if ($taken) {
                            $fail('Bu adda rol artıq var. Başqa ad yazın.');
                        }
                    }),
                Forms\Components\Toggle::make('own_projects_only')
                    ->label('Yalnız öz layihələri')
                    ->helperText('Layihə səviyyəli hüquqlar yalnız üzv olduğu layihələrə şamil olunur.'),
                Forms\Components\Toggle::make('active')
                    ->label('Aktiv')
                    ->default(true),
            ]),

            Section::make('İcazə matrisi')->columns(2)->schema($matrix),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Ad')
                    ->searchable(),
                Tables\Columns\IconColumn::make('own_projects_only')
                    ->label('Öz layihələri')
                    ->boolean(),
                Tables\Columns\IconColumn::make('active')
                    ->label('Aktiv')
                    ->boolean(),
            ])
            ->defaultSort('id')
            ->actions([
                Actions\EditAction::make(),
                static::deleteAction(Actions\DeleteAction::make()),
            ])
            ->bulkActions([]);
    }

    /**
     * «Sil» hər rolda görünür; silinə bilməyən rolda (əsas rol) modal SƏBƏBİ
     * yazır və təsdiq düyməsi olmur.
     * Əvvəl düymə səssizcə gizlənirdi. `before` qapısı xam Livewire
     * `mountAction` çağırışını da dayandırır. İşçiyə təyin olunmuş rolu
     * `Role::deleting` saxlayır — səbəb bildirişdə görünür.
     */
    public static function deleteAction(Actions\DeleteAction $action): Actions\DeleteAction
    {
        $blocker = fn (Role $record): ?string => $record->deletionBlocker();

        return $action
            ->label('Sil')
            ->modalHeading(fn (Role $record): string => $blocker($record) ? 'Rol silinə bilməz' : 'Rolu sil')
            ->modalDescription(fn (Role $record): string => $blocker($record) ?? 'Rol birdəfəlik silinəcək. Davam edilsin?')
            ->modalSubmitAction(fn (Role $record, $action) => $blocker($record) ? false : $action)
            ->before(function (Actions\DeleteAction $action, Role $record) use ($blocker): void {
                if ($reason = $blocker($record)) {
                    Notification::make()->danger()->title('Rol silinmədi')->body($reason)->send();
                    $action->cancel();
                }
            })
            ->after(fn () => AccessMatrix::flushCache());
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRoles::route('/'),
            'create' => Pages\CreateRole::route('/create'),
            'edit' => Pages\EditRole::route('/{record}/edit'),
        ];
    }
}
