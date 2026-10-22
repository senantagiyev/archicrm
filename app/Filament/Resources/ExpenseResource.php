<?php

namespace App\Filament\Resources;

use App\Enums\ExpenseCategory;
use App\Enums\ExpenseStatus;
use App\Filament\Resources\ExpenseResource\Pages;
use App\Models\Expense;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Ofis xərcləri (2026-10-22): layihəyə bağlı deyil. Hüquq `ExpensePolicy`-dədir
 * (Domain::Payments, «yalnız öz layihələri» rolları üçün bağlıdır), ona görə
 * siyahı sorğusunda layihə süzgəci yoxdur.
 */
class ExpenseResource extends Resource
{
    protected static ?string $model = Expense::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static string|\UnitEnum|null $navigationGroup = 'Maliyyə';

    protected static ?int $navigationSort = 30;

    protected static ?string $navigationLabel = 'Xərclər';

    protected static ?string $modelLabel = 'Xərc';

    protected static ?string $pluralModelLabel = 'Xərclər';

    public static function form(Schema $form): Schema
    {
        return $form->schema([
            Section::make('Xərc məlumatları')->columns(2)->schema([
                Forms\Components\Select::make('category')
                    ->label('Kateqoriya')
                    ->options(collect(ExpenseCategory::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()]))
                    ->default(ExpenseCategory::Other->value)
                    ->required()
                    ->native(false),
                Forms\Components\TextInput::make('vendor')
                    ->label('Təchizatçı / qarşı tərəf')
                    ->maxLength(191),
                Forms\Components\DatePicker::make('date')
                    ->label('Tarix')
                    ->default(now())
                    ->required()
                    ->native(false),
                Forms\Components\TextInput::make('amount')
                    ->label('Məbləğ')
                    ->numeric()
                    ->required()
                    ->minValue(0.01)
                    ->suffix('₼'),
                // AZN only, on purpose: nothing converts currencies, so every
                // report summed USD and AZN as if they were the same unit. Offering
                // the choice made the totals quietly wrong; re-enable it together
                // with a conversion rate, not before.
                Forms\Components\Select::make('currency')
                    ->label('Valyuta')
                    ->options(['AZN' => 'AZN'])
                    ->default('AZN')
                    ->required()
                    ->disabled()
                    ->dehydrated()
                    ->helperText('Hazırda yalnız AZN dəstəklənir — məzənnə çevrilməsi yoxdur.')
                    ->native(false),
                Forms\Components\Select::make('status')
                    ->label('Status')
                    ->options(collect(ExpenseStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()]))
                    ->default(ExpenseStatus::Pending->value)
                    ->required()
                    ->live()
                    ->native(false),
                Forms\Components\Select::make('approved_by_user_id')
                    ->label('Təsdiqləyən')
                    ->options(fn () => User::where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->native(false)
                    ->visible(fn (Get $get) => in_array($get('status'), [
                        ExpenseStatus::Approved->value,
                        ExpenseStatus::Paid->value,
                    ], true)),
            ]),

            Section::make()->schema([
                Forms\Components\Textarea::make('description')
                    ->label('Təsvir')
                    ->rows(3)
                    ->autosize()
                    ->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('date')
                    ->label('Tarix')
                    ->date('d.m.Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('category')
                    ->label('Kateqoriya')
                    ->badge()
                    ->formatStateUsing(fn (ExpenseCategory $state) => $state->label()),
                Tables\Columns\TextColumn::make('vendor')
                    ->label('Təchizatçı')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('amount')
                    ->label('Məbləğ')
                    ->formatStateUsing(fn ($state, Expense $record): string => Money::format($state, $record->currency))
                    ->alignEnd()
                    ->sortable()
                    ->summarize(static::amountSummaries()),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (ExpenseStatus $state) => $state->label())
                    ->color(fn (ExpenseStatus $state) => $state->color()),
                Tables\Columns\TextColumn::make('creator.name')
                    ->label('Yaradan')
                    ->toggleable()
                    ->toggledHiddenByDefault(true),
            ])
            ->defaultSort('date', 'desc')
            ->filters([
                // Maliyyə icmalındakı ayla eyni sərhəd: ayın 1-i … son günü.
                Tables\Filters\SelectFilter::make('month')
                    ->label('Ay')
                    ->options(fn () => PaymentResource::monthOptions())
                    ->query(fn (Builder $query, array $data) => static::whereInMonth($query, $data['value'] ?? null)),
                Tables\Filters\Filter::make('period')
                    ->label('Dövr')
                    ->schema([
                        Forms\Components\DatePicker::make('from')->label('Tarixdən')->native(false),
                        Forms\Components\DatePicker::make('until')->label('Tarixədək')->native(false),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('date', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('date', '<=', $date))),
                Tables\Filters\SelectFilter::make('category')
                    ->label('Kateqoriya')
                    ->options(collect(ExpenseCategory::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])),
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->options(collect(ExpenseStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])),
            ])
            ->actions([
                Actions\EditAction::make(),
                Actions\DeleteAction::make()->requiresConfirmation(),
            ])
            ->bulkActions([]);
    }

    /**
     * Cədvəlin altı. «Xərc cəmi» Maliyyə icmalındakı «Ofis xərcləri» ilə EYNİ
     * qaydadır (`ExpenseStatus::costBearing()` — rədd edilənlər xaric). Əvvəl tək
     * «Cəm» rədd edilmiş xərcləri də toplayırdı: ay süzgəcində 100 ₼ təsdiqlənmiş
     * + 800 ₼ rədd edilmiş = «Cəm 900 ₼», icmal isə həmin ay üçün 100 ₼ deyirdi.
     * Rədd edilənlər ayrıca sətirdədir ki, cəmlər tutuşdurulsun.
     *
     * @return array<int, Tables\Columns\Summarizers\Sum>
     */
    public static function amountSummaries(): array
    {
        $money = fn ($state): string => Money::format($state);

        return [
            Tables\Columns\Summarizers\Sum::make('cost')
                ->label('Xərc cəmi (rədd edilənlər xaric)')
                ->formatStateUsing($money)
                ->query(fn (QueryBuilder $query) => $query->whereIn('status', ExpenseStatus::costBearing())),
            Tables\Columns\Summarizers\Sum::make('rejected')
                ->label('Rədd edilib')
                ->formatStateUsing($money)
                ->query(fn (QueryBuilder $query) => $query->where('status', ExpenseStatus::Rejected->value)),
        ];
    }

    public static function whereInMonth(Builder $query, ?string $month): Builder
    {
        if (blank($month) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return $query;
        }

        $start = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $month.'-01 00:00:00', config('app.timezone'));

        return $query
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<=', $start->endOfMonth()->toDateString());
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListExpenses::route('/'),
            'create' => Pages\CreateExpense::route('/create'),
            'edit' => Pages\EditExpense::route('/{record}/edit'),
        ];
    }
}
