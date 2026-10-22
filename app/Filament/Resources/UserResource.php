<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\Role;
use App\Models\User;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|\UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Komanda';

    protected static ?string $modelLabel = 'Əməkdaş';

    protected static ?string $pluralModelLabel = 'Komanda';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $form): Schema
    {
        return $form->schema([
            Section::make()->columns(2)->schema([
                Forms\Components\TextInput::make('name')
                    ->label('Ad, soyad')
                    ->required()
                    ->maxLength(191),
                Forms\Components\TextInput::make('email')
                    ->label('E-poçt')
                    ->email()
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(191),
                Forms\Components\TextInput::make('phone')
                    ->label('Telefon')
                    ->tel()
                    ->maxLength(32),
                // TƏK «Rol» seçimi (sahibkar, 2026-10-22): «baza / xüsusi rol»
                // fərqi yoxdur. Seçilən sətir `role_id`-yə yazılır, `users.role`
                // (kodun bildiriş/sahibkar yoxlamaları üçün baza rolu) ondan
                // çıxarılır — `applyRole()`.
                Forms\Components\Select::make('role_id')
                    ->label('Rol')
                    // Studiyanın kataloqu: Role-un qlobal scope-u yoxdur, yad
                    // studiyanın rolu siyahıya düşməməlidir (Select `in`
                    // qaydası da yalnız bu id-ləri qəbul edir).
                    ->options(fn (?User $record): array => static::roleOptions($record))
                    ->afterStateHydrated(function (Forms\Components\Select $component, ?User $record): void {
                        if ($record !== null) {
                            $component->state(Role::effectiveFor($record)?->getKey());
                        }
                    })
                    ->required()
                    ->searchable()
                    ->native(false),
                Forms\Components\TextInput::make('password')
                    ->label('Şifrə')
                    ->password()
                    ->revealable()
                    ->required(fn (string $operation) => $operation === 'create')
                    ->dehydrated(fn (?string $state) => filled($state))
                    ->minLength(8)
                    ->maxLength(191),
                Forms\Components\Toggle::make('is_active')
                    ->label('Aktivdir')
                    ->default(true)
                    ->inline(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Ad, soyad')
                    ->searchable()
                    ->sortable()
                    ->description(fn (User $r) => $r->email),
                Tables\Columns\TextColumn::make('role_name')
                    ->label('Rol')
                    ->badge()
                    ->state(fn (User $record): string => $record->roleName()),
                Tables\Columns\TextColumn::make('phone')
                    ->label('Telefon')
                    ->toggleable(),
                Tables\Columns\IconColumn::make('is_active')
                    ->label('Aktiv')
                    ->boolean(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('role_id')
                    ->label('Rol')
                    ->options(fn (): array => static::roleOptions(null))
                    // Kodla yaradılmış (role_id-siz) işçi baza rolunun açarı ilə
                    // tapılır.
                    ->query(function (Builder $query, array $data): Builder {
                        $role = filled($data['value'] ?? null) ? Role::find($data['value']) : null;

                        if ($role === null) {
                            return $query;
                        }

                        return $query->where(fn (Builder $inner) => $inner
                            ->where('role_id', $role->getKey())
                            ->orWhere(fn (Builder $legacy) => $legacy->whereNull('role_id')->where('role', $role->key)));
                    }),
            ])
            ->actions([
                Actions\EditAction::make(),
            ])
            ->bulkActions([]);
    }

    /**
     * Seçilə bilən rollar: aktiv rollar + işçinin hazırkı rolu (deaktiv olsa
     * belə — əks halda forma onu boş göstərərdi).
     *
     * @return array<int, string>
     */
    public static function roleOptions(?User $record): array
    {
        $currentId = $record ? Role::effectiveFor($record)?->getKey() : null;

        return Role::query()
            ->where(fn (Builder $query) => $query->where('active', true)->when($currentId, fn (Builder $q) => $q->orWhere('roles.id', $currentId)))
            ->reorder()
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * Seçilmiş roldan `users.role` (baza rolu) çıxarılır. Rol mövcud deyilsə
     * (saxta Livewire state) yazılmır — 422.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function applyRole(array $data): array
    {
        if (! array_key_exists('role_id', $data)) {
            return $data;
        }

        $role = Role::query()->whereKey($data['role_id'])->first();

        if ($role === null) {
            throw ValidationException::withMessages(['data.role_id' => 'Seçilmiş rol tapılmadı.']);
        }

        $data['role'] = $role->baseStaffRole()->value;

        return $data;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
