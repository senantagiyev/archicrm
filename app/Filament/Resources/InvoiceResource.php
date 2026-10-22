<?php

namespace App\Filament\Resources;

use App\Enums\InvoiceStatus;
use App\Filament\Concerns\ScopesToOwnProjects;
use App\Filament\Resources\InvoiceResource\Pages;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Project;
use App\Support\AccessMatrix;
use App\Support\Money;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class InvoiceResource extends Resource
{
    use ScopesToOwnProjects;

    protected static ?string $model = Invoice::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-currency-dollar';

    protected static string|\UnitEnum|null $navigationGroup = 'Maliyyə';

    protected static ?string $navigationLabel = 'Hesab-fakturalar';

    protected static ?string $modelLabel = 'Hesab-faktura';

    protected static ?string $pluralModelLabel = 'Hesab-fakturalar';

    protected static ?string $recordTitleAttribute = 'number';

    public static function form(Schema $form): Schema
    {
        return $form->schema([
            Section::make('Əsas məlumatlar')->columns(2)->schema([
                Forms\Components\Select::make('project_id')
                    ->label('Layihə')
                    ->options(fn () => static::projectOptions())
                    ->searchable()
                    ->preload()
                    ->required()
                    ->native(false)
                    ->live()
                    ->afterStateUpdated(function (Set $set, $state): void {
                        $clientId = Project::query()->whereKey($state)->value('client_id');
                        if ($clientId !== null) {
                            $set('client_id', $clientId);
                        }
                    }),
                Forms\Components\Select::make('client_id')
                    ->label('Müştəri')
                    ->options(fn () => Client::query()->orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->preload()
                    ->required()
                    ->native(false),
                Forms\Components\TextInput::make('number')
                    ->label('Nömrə')
                    ->required()
                    ->maxLength(64),
                Forms\Components\Select::make('status')
                    ->label('Status')
                    // «Qismən ödənilib»/«Ödənilib» artıq ödənilmiş məbləğdən
                    // avtomatik çıxarılır; «Qaralama» və «Ləğv edilib» isə
                    // avtomatik keçidə düşmür.
                    ->helperText('Ödəniş statusları ödənilmiş məbləğə görə avtomatik yenilənir.')
                    ->options(collect(InvoiceStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()]))
                    ->default(InvoiceStatus::Draft->value)
                    ->required()
                    ->native(false),
                Forms\Components\DatePicker::make('issue_date')
                    ->label('Kəsilmə tarixi')
                    ->default(now())
                    ->native(false),
                Forms\Components\DatePicker::make('due_date')
                    ->label('Ödəniş tarixi')
                    ->native(false),
            ]),

            Section::make('Məbləğlər')->columns(3)->schema([
                // AZN only, on purpose — `ExpenseResource.php` ilə eyni qayda.
                // Sahə SƏRBƏST MƏTN idi (`maxLength(3)`), yəni operator «USD»
                // yaza bilirdi, halbuki heç bir yerdə məzənnə çevrilməsi yoxdur:
                // köhnə rentabellik hesabatı debitor borcu
                // `SUM(total - paid_amount)` kimi valyutadan ASILI OLMADAN yığır,
                // `PortfolioFinanceStats` isə nəticəni ₼ işarəsi ilə göstərir —
                // 1 000 $ faktura kartda 1 000 ₼ borc kimi görünürdü. Seçimi
                // açmaq üçün əvvəlcə məzənnə mexanizmi lazımdır, ondan sonra.
                Forms\Components\Select::make('currency')
                    ->label('Valyuta')
                    ->options(['AZN' => 'AZN'])
                    ->default('AZN')
                    ->required()
                    ->disabled()
                    ->dehydrated()
                    ->helperText('Hazırda yalnız AZN dəstəklənir — məzənnə çevrilməsi yoxdur.')
                    ->native(false),
                // `total` artıq əl ilə yazılmır — SEÇİM: oxunaqlı (disabled +
                // dehydrated(false)) edildi. Səbəb: sahə formadan ümumiyyətlə
                // göndərilmədiyi üçün model onu `subtotal + tax` kimi yenidən
                // hesablayır və operatorun yanlış rəqəmi ilə modelin hesabladığı
                // rəqəm arasında «hansı qalib gəldi?» sualı heç yaranmır.
                // Aşağıdakı `afterStateUpdated` isə yekunu DƏRHAL ekranda
                // göstərir ki, istifadəçi nəticəni saxlamadan əvvəl görsün.
                Forms\Components\TextInput::make('subtotal')
                    ->label('Ara cəm')
                    ->numeric()
                    ->default(0)
                    ->minValue(0)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set) => $set(
                        'total',
                        round((float) $get('subtotal') + (float) $get('tax'), 2),
                    ))
                    ->prefix(fn (Get $get) => $get('currency')),
                Forms\Components\TextInput::make('tax')
                    ->label('Vergi')
                    ->numeric()
                    ->default(0)
                    ->minValue(0)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set) => $set(
                        'total',
                        round((float) $get('subtotal') + (float) $get('tax'), 2),
                    ))
                    ->prefix(fn (Get $get) => $get('currency')),
                Forms\Components\TextInput::make('total')
                    ->label('Ümumi məbləğ')
                    ->helperText('Ara cəm + vergi — avtomatik hesablanır.')
                    ->numeric()
                    ->default(0)
                    ->disabled()
                    ->dehydrated(false)
                    ->prefix(fn (Get $get) => $get('currency')),
                Forms\Components\TextInput::make('paid_amount')
                    ->label('Ödənilmiş məbləğ')
                    ->helperText('Sənədin öz qeydidir, ümumi məbləğdən çox ola bilməz. Pulun daxil olması «Ödənişlər» bölməsində qeyd olunur — maliyyə icmalı və borc yalnız oradan hesablanır.')
                    ->numeric()
                    ->default(0)
                    ->minValue(0)
                    // Artıq ödənişi formada da dayandırırıq ki, istifadəçi model
                    // istisnası əvəzinə sahənin altında normal xəta mesajı görsün.
                    ->maxValue(fn (Get $get) => (float) $get('total'))
                    ->prefix(fn (Get $get) => $get('currency')),
            ]),

            Section::make()->schema([
                Forms\Components\Textarea::make('notes')
                    ->label('Qeydlər')
                    ->rows(3)
                    ->autosize(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')
                    ->label('Nömrə')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('client.name')
                    ->label('Müştəri')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('project.name')
                    ->label('Layihə')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (InvoiceStatus $state) => $state->label())
                    ->color(fn (InvoiceStatus $state) => $state->color()),
                Tables\Columns\TextColumn::make('total')
                    ->label('Ümumi')
                    ->formatStateUsing(fn ($state, Invoice $r): string => Money::format($state, $r->currency))
                    ->alignEnd()
                    ->sortable(),
                // Sənədin öz qeydi — pul «Ödənişlər»dən hesablanır (form izahına bax).
                Tables\Columns\TextColumn::make('paid_amount')
                    ->label('Ödənilib (sənəd üzrə)')
                    ->formatStateUsing(fn ($state, Invoice $r): string => Money::format($state, $r->currency))
                    ->alignEnd()
                    ->sortable(),
                Tables\Columns\TextColumn::make('due_date')
                    ->label('Ödəniş tarixi')
                    ->date('d.m.Y')
                    // «Vaxtı keçib» statusunu heç bir əmr avtomatik qoymur — gecikmə
                    // tarixdən göstərilir (Invoice::isOverdue).
                    ->color(fn (Invoice $r) => $r->isOverdue() ? 'danger' : null)
                    ->description(fn (Invoice $r) => $r->isOverdue() ? 'Vaxtı keçib' : null)
                    ->sortable(),
                Tables\Columns\TextColumn::make('issue_date')
                    ->label('Kəsilmə tarixi')
                    ->date('d.m.Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->options(collect(InvoiceStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])),
                Tables\Filters\SelectFilter::make('project_id')
                    ->label('Layihə')
                    ->options(fn () => static::projectOptions())
                    ->searchable(),
            ])
            ->actions([
                Actions\EditAction::make(),
                // Issued invoices are never physically deleted — they are cancelled
                // (state machine, TZ §9.4). Only drafts may be hard-deleted.
                Actions\Action::make('cancel')
                    ->label('Ləğv et')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Hesab-faktura ləğv ediləcək. Bu əməliyyat jurnalda qeyd olunur.')
                    // Custom action policy-ni ÖZÜ yoxlamır: əvvəl Ödənişlər = Baxış
                    // olan layihə meneceri də «Ləğv et» düyməsini görüb basırdı.
                    ->visible(fn (Invoice $r) => ! in_array($r->status, [InvoiceStatus::Draft, InvoiceStatus::Cancelled], true)
                        && auth()->user()?->can('update', $r))
                    ->action(fn (Invoice $r) => $r->update(['status' => InvoiceStatus::Cancelled])),
                Actions\DeleteAction::make()
                    ->visible(fn (Invoice $r) => $r->status === InvoiceStatus::Draft),
            ])
            ->bulkActions([]);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['number', 'project.name', 'client.name'];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInvoices::route('/'),
            'create' => Pages\CreateInvoice::route('/create'),
            'edit' => Pages\EditInvoice::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if ($user && AccessMatrix::requiresOwnProject($user)) {
            $query->whereHas('project', fn (Builder $project) => $project
                ->where('manager_user_id', $user->id)
                ->orWhereHas('members', fn (Builder $member) => $member->whereKey($user->id)));
        }

        return $query;
    }
}
