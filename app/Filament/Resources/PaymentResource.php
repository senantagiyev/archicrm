<?php

namespace App\Filament\Resources;

use App\Enums\PaymentStatus;
use App\Filament\Concerns\OptimisticLock;
use App\Filament\Concerns\ScopesToOwnProjects;
use App\Filament\Resources\PaymentResource\Pages;
use App\Models\Client;
use App\Models\Payment;
use App\Models\Project;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;

/**
 * Maliyyə → Ödənişlər — mühasibin əsas iş ekranı (sahibkarın 12-ci bəndi).
 *
 * Status üç vəziyyətdən biridir və HƏMİŞƏ tarixdən çıxarılır
 * (`Payment::effectiveStatus()`, `FinanceSummary` ilə eyni tərif):
 *  - Ödənilib   — status «paid» (fakt tarixi `paid_at`);
 *  - Gecikib    — ödənilməyib VƏ plan tarixi keçib;
 *  - Gözlənilir — ödənilməyib, plan tarixi bu gün/gələcəkdə və ya yazılmayıb.
 * Bu üç qrup bir-birini kəsmir, ona görə cədvəlin altındakı cəmlər
 * («Ödənilib + Gözlənilir + Gecikib = Cəmi») ikiqat saymır.
 *
 * Forma və cədvəl köhnə `PaymentsRelationManager` ilə paylaşılır. Hüquq:
 * `PaymentPolicy` (Domain::Payments + öz layihəsi).
 */
class PaymentResource extends Resource
{
    use ScopesToOwnProjects;

    /** Ödəniş üsulları. Sütun sərbəst mətndir — köhnə dəyər olduğu kimi göstərilir. */
    public const METHODS = [
        'bank' => 'Bank köçürməsi',
        'cash' => 'Nağd',
        'card' => 'Kart',
    ];

    protected static ?string $model = Payment::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static string|\UnitEnum|null $navigationGroup = 'Maliyyə';

    protected static ?int $navigationSort = 15;

    protected static ?string $navigationLabel = 'Ödənişlər';

    protected static ?string $modelLabel = 'Ödəniş';

    protected static ?string $pluralModelLabel = 'Ödənişlər';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $form): Schema
    {
        return $form->schema(static::formFields(withProject: true))->columns(2);
    }

    /**
     * @return array<int, Component|Forms\Components\Field>
     */
    public static function formFields(bool $withProject): array
    {
        $fields = [];

        if ($withProject) {
            $fields[] = Forms\Components\Select::make('project_id')
                ->label('Layihə')
                ->options(fn () => static::projectOptions())
                ->in(fn () => array_keys(static::projectOptions()))
                ->searchable()
                ->required()
                ->native(false)
                ->columnSpanFull();
        }

        return [
            ...$fields,
            Forms\Components\TextInput::make('title')
                ->label('Təyinat')
                ->placeholder('Avans / 2-ci mərhələ ödənişi ...')
                ->required()
                ->maxLength(191)
                ->columnSpanFull(),
            Forms\Components\TextInput::make('amount')
                ->label('Məbləğ')
                ->numeric()
                ->required()
                ->minValue(0.01)
                ->suffix('₼'),
            Forms\Components\DatePicker::make('due_date')
                ->label('Plan tarixi (son ödəniş günü)')
                ->helperText('Bu tarix keçib və ödəniş daxil olmayıbsa, status avtomatik «Gecikib» olur.')
                ->native(false),
            // «Gecikib» əl ilə seçilmir — tarixdən çıxarılır (Payment::syncStatusWithDates).
            Forms\Components\Select::make('status')
                ->label('Ödənilibmi?')
                ->options([
                    PaymentStatus::Pending->value => 'Xeyr — gözlənilir',
                    PaymentStatus::Paid->value => 'Bəli — ödənilib',
                ])
                ->formatStateUsing(fn ($state) => static::statusValue($state) === PaymentStatus::Paid->value
                    ? PaymentStatus::Paid->value
                    : PaymentStatus::Pending->value)
                ->default(PaymentStatus::Pending->value)
                ->required()
                ->live()
                ->native(false),
            Forms\Components\DatePicker::make('paid_at')
                ->label('Ödənilmə tarixi')
                ->native(false)
                ->maxDate(fn () => today())
                ->default(fn () => today())
                ->required(fn (Get $get) => $get('status') === PaymentStatus::Paid->value)
                ->visible(fn (Get $get) => $get('status') === PaymentStatus::Paid->value),
            Forms\Components\Select::make('method')
                ->label('Ödəniş üsulu')
                ->options(fn (?Payment $record) => static::methodOptions($record?->method))
                ->native(false)
                ->visible(fn (Get $get) => $get('status') === PaymentStatus::Paid->value),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['project' => fn ($q) => $q->withTrashed()->with('client')]))
            ->columns(static::tableColumns(withProject: true))
            ->defaultSort(fn (Builder $query): Builder => static::accountantOrder($query))
            ->recordClasses(fn (Payment $record) => $record->effectiveStatus() === PaymentStatus::Overdue
                ? 'bg-red-50 dark:bg-red-950/30'
                : null)
            ->filters(static::tableFilters(withProject: true))
            ->actions(static::tableActions(inRelationManager: false))
            ->bulkActions([]);
    }

    /** @return array<int, Tables\Columns\Column> */
    public static function tableColumns(bool $withProject): array
    {
        return array_values(array_filter([
            $withProject
                ? Tables\Columns\TextColumn::make('project.name')
                    ->label('Layihə')
                    ->description(fn (Payment $record) => $record->project?->trashed()
                        ? 'Layihə silinib'
                        : $record->project?->client?->name)
                    ->url(fn (Payment $record) => $record->project && ! $record->project->trashed()
                        ? ProjectResource::getUrl('edit', ['record' => $record->project])
                        : null)
                    ->searchable()
                    ->sortable()
                : null,
            Tables\Columns\TextColumn::make('title')
                ->label('Təyinat')
                ->searchable()
                ->wrap(),
            Tables\Columns\TextColumn::make('amount')
                ->label('Məbləğ')
                ->formatStateUsing(fn ($state): string => Money::format($state))
                ->alignEnd()
                ->weight('bold')
                ->sortable()
                ->summarize(static::statusSummaries()),
            Tables\Columns\TextColumn::make('due_date')
                ->label('Plan tarixi')
                ->date('d.m.Y')
                ->placeholder('Tarix yoxdur')
                ->color(fn (Payment $record) => $record->effectiveStatus() === PaymentStatus::Overdue ? 'danger' : null)
                ->description(fn (Payment $record) => ($days = $record->daysOverdue()) !== null
                    ? $days.' gün gecikir'
                    : null)
                ->sortable(),
            Tables\Columns\TextColumn::make('paid_at')
                ->label('Ödənilmə tarixi')
                ->date('d.m.Y')
                ->placeholder('—')
                // Üsul yalnız ödənilmiş sətirdə: əvvəl «Ödənişi geri al» üsulu
                // silmirdi və o, boş tarixin altında çaşdırırdı (köhnə sətirlərdə qalıb).
                ->description(fn (Payment $record) => static::methodLabel($record))
                ->sortable(),
            Tables\Columns\TextColumn::make('status')
                ->label('Status')
                ->badge()
                ->state(fn (Payment $record) => $record->effectiveStatus())
                ->formatStateUsing(fn (PaymentStatus $state) => $state->label())
                ->color(fn (PaymentStatus $state) => $state->color()),
        ]));
    }

    /**
     * Cədvəlin altında: Cəmi + status üzrə cəmlər. Qruplar bir-birini kəsmir
     * (sinif izahına bax), cəm süzgəcə tabedir.
     *
     * @return array<int, Sum>
     */
    public static function statusSummaries(): array
    {
        $today = fn (): string => today()->toDateString();
        $money = fn ($state): string => Money::format($state);

        return [
            Sum::make('total')->formatStateUsing($money)->label('Cəmi'),
            Sum::make('paid')->formatStateUsing($money)->label('Ödənilib')
                ->query(fn (QueryBuilder $query) => $query->where('status', PaymentStatus::Paid->value)),
            Sum::make('pending')->formatStateUsing($money)->label('Gözlənilir')
                ->query(fn (QueryBuilder $query) => $query
                    ->where('status', '!=', PaymentStatus::Paid->value)
                    ->where(fn (QueryBuilder $inner) => $inner
                        ->whereNull('due_date')
                        ->orWhereDate('due_date', '>=', $today()))),
            Sum::make('overdue')->formatStateUsing($money)->label('Gecikib')
                ->query(fn (QueryBuilder $query) => $query
                    ->where('status', '!=', PaymentStatus::Paid->value)
                    ->whereNotNull('due_date')
                    ->whereDate('due_date', '<', $today())),
        ];
    }

    /** @return array<int, Tables\Filters\BaseFilter> */
    public static function tableFilters(bool $withProject): array
    {
        return array_values(array_filter([
            Tables\Filters\SelectFilter::make('state')
                ->label('Status')
                ->options([
                    PaymentStatus::Paid->value => PaymentStatus::Paid->label(),
                    PaymentStatus::Pending->value => PaymentStatus::Pending->label(),
                    PaymentStatus::Overdue->value => PaymentStatus::Overdue->label(),
                ])
                ->query(fn (Builder $query, array $data) => static::whereEffectiveStatus($query, $data['value'] ?? null)),
            $withProject
                ? Tables\Filters\SelectFilter::make('project_id')
                    ->label('Layihə')
                    ->options(fn () => static::projectOptions())
                    ->searchable()
                : null,
            $withProject
                ? Tables\Filters\SelectFilter::make('client')
                    ->label('Müştəri')
                    ->options(fn () => static::clientOptions())
                    ->searchable()
                    ->query(fn (Builder $query, array $data) => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $q, $clientId) => $q->whereHas('project', fn (Builder $project) => $project->where('client_id', $clientId)),
                    ))
                : null,
            Tables\Filters\Filter::make('month')
                ->label('Ay')
                ->schema([
                    Forms\Components\Select::make('month')
                        ->label('Ay')
                        ->options(fn () => static::monthOptions())
                        ->native(false),
                    Forms\Components\Select::make('basis')
                        ->label('Hansı tarixə görə')
                        ->options([
                            'due' => 'Plan tarixi',
                            'paid' => 'Ödənilmə tarixi',
                        ])
                        ->default('due')
                        ->selectablePlaceholder(false)
                        ->native(false),
                ])
                ->columns(2)
                ->query(fn (Builder $query, array $data) => static::whereInMonth($query, $data['month'] ?? null, $data['basis'] ?? 'due'))
                ->indicateUsing(function (array $data): ?string {
                    if (blank($data['month'] ?? null)) {
                        return null;
                    }

                    $label = static::monthOptions()[$data['month']] ?? $data['month'];

                    return ($data['basis'] ?? 'due') === 'paid'
                        ? 'Ödənilib: '.$label
                        : 'Plan tarixi: '.$label;
                }),
            // Silinmiş layihənin ödənişləri Maliyyə icmalında və Dashboard-da
            // SAYILMIR (`FinanceSummary::livePayments()`); siyahı onları əvvəl
            // göstərirdi və altdakı «Gecikib»/«Ödənilib» cəmləri icmaldakı
            // rəqəmdən böyük çıxırdı. İndi defolt eyni qaydadır, lazım olsa
            // süzgəclə açılır.
            $withProject
                ? Tables\Filters\TernaryFilter::make('deleted_projects')
                    ->label('Silinmiş layihələrin ödənişləri')
                    ->placeholder('Göstərilmir (icmalda olduğu kimi)')
                    ->trueLabel('Onları da göstər')
                    ->falseLabel('Yalnız silinmiş layihələr')
                    ->queries(
                        true: fn (Builder $query) => $query,
                        false: fn (Builder $query) => $query->whereDoesntHave('project'),
                        blank: fn (Builder $query) => static::withoutDeletedProjects($query),
                    )
                : null,
        ]));
    }

    /** Silinmiş layihələrin ödənişləri xaric — `FinanceSummary::livePayments()` ilə eyni qayda. */
    public static function withoutDeletedProjects(Builder $query): Builder
    {
        return $query->whereHas('project');
    }

    /**
     * Mühasib üçün defolt sıra: əvvəl ödənilməmişlər — ən köhnə plan tarixi
     * yuxarıda (gecikmiş borc birinci görünür), tarixsizlər onlardan sonra;
     * sonra ödənilmişlər — ən son daxil olan yuxarıda. Əvvəl sadəcə
     * `due_date ASC` idi: illər əvvəl ödənilmiş sətirlər birinci səhifəni
     * tuturdu, tarixsiz ödənişlər isə hamısından yuxarı çıxırdı.
     */
    public static function accountantOrder(Builder $query): Builder
    {
        $paid = PaymentStatus::Paid->value;
        $status = $query->qualifyColumn('status');
        $due = $query->qualifyColumn('due_date');

        return $query
            ->orderByRaw("CASE WHEN {$status} = ? THEN 1 ELSE 0 END", [$paid])
            ->orderByRaw("CASE WHEN {$status} <> ? AND {$due} IS NULL THEN 1 ELSE 0 END", [$paid])
            ->orderByRaw("CASE WHEN {$status} <> ? THEN {$due} END ASC", [$paid])
            ->orderByDesc($query->qualifyColumn('paid_at'))
            ->orderByDesc($query->qualifyColumn('id'));
    }

    /** @return array<int, Actions\Action> */
    public static function tableActions(bool $inRelationManager): array
    {
        $edit = Actions\EditAction::make();

        if ($inRelationManager) {
            $edit->using(OptimisticLock::updateUsing());
        }

        return [
            Actions\Action::make('markPaid')
                ->label('Ödənildi')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (Payment $record) => $record->status !== PaymentStatus::Paid
                    && auth()->user()?->can('update', $record))
                ->modalHeading(fn (Payment $record) => 'Ödənişi qeyd et: '.$record->title)
                ->modalDescription(fn (Payment $record) => Money::format($record->amount)
                    .($record->project ? ' — '.$record->project->name : ''))
                ->modalSubmitActionLabel('Ödənildi')
                ->schema([
                    Forms\Components\DatePicker::make('paid_at')
                        ->label('Ödənilmə tarixi')
                        ->default(fn () => today())
                        ->maxDate(fn () => today())
                        ->required()
                        ->native(false),
                    Forms\Components\Select::make('method')
                        ->label('Ödəniş üsulu')
                        ->options(self::METHODS)
                        ->default('bank')
                        ->required()
                        ->native(false),
                ])
                ->action(fn (Payment $record, array $data) => static::markPaid($record, $data['paid_at'], $data['method'])),
            Actions\Action::make('markUnpaid')
                ->label('Ödənişi geri al')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('gray')
                ->visible(fn (Payment $record) => $record->status === PaymentStatus::Paid
                    && auth()->user()?->can('update', $record))
                ->requiresConfirmation()
                ->modalDescription('Ödəniş yenidən «ödənilməmiş» sayılacaq; status plan tarixinə görə «Gözlənilir» və ya «Gecikib» olacaq.')
                ->action(fn (Payment $record) => $record->update([
                    'status' => PaymentStatus::Pending,
                    'paid_at' => null,
                    'method' => null,
                ])),
            $edit,
            Actions\DeleteAction::make()->requiresConfirmation(),
        ];
    }

    /**
     * «Ödənildi» əməliyyatı. Tarix gün kimi seçilir və həmin günün başlanğıcı
     * (tətbiqin saat qurşağında) yazılır — ay sərhədində pul düzgün aya düşür.
     */
    public static function markPaid(Payment $payment, mixed $paidAt, ?string $method): void
    {
        $date = Carbon::parse($paidAt, config('app.timezone'))->startOfDay();

        if ($date->isAfter(today())) {
            throw new \RuntimeException('Ödənilmə tarixi gələcəkdə ola bilməz.');
        }

        $payment->update([
            'status' => PaymentStatus::Paid,
            'paid_at' => $date,
            'method' => $method,
        ]);
    }

    /** Ekrandakı (tarixdən çıxarılan) statusa görə süzgəc. */
    public static function whereEffectiveStatus(Builder $query, ?string $status): Builder
    {
        $today = today()->toDateString();

        return match ($status) {
            PaymentStatus::Paid->value => $query->where('status', PaymentStatus::Paid->value),
            PaymentStatus::Overdue->value => $query
                ->where('status', '!=', PaymentStatus::Paid->value)
                ->whereNotNull('due_date')
                ->whereDate('due_date', '<', $today),
            PaymentStatus::Pending->value => $query
                ->where('status', '!=', PaymentStatus::Paid->value)
                ->where(fn (Builder $inner) => $inner->whereNull('due_date')->orWhereDate('due_date', '>=', $today)),
            default => $query,
        };
    }

    public static function whereInMonth(Builder $query, ?string $month, string $basis): Builder
    {
        if (blank($month) || ! preg_match('/^\d{4}-\d{2}$/', $month)) {
            return $query;
        }

        $start = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $month.'-01 00:00:00', config('app.timezone'));
        $end = $start->endOfMonth();

        if ($basis === 'paid') {
            return $query
                ->where('status', PaymentStatus::Paid->value)
                ->where('paid_at', '>=', $start->format('Y-m-d H:i:s'))
                ->where('paid_at', '<=', $end->format('Y-m-d H:i:s'));
        }

        return $query
            ->whereDate('due_date', '>=', $start->toDateString())
            ->whereDate('due_date', '<=', $end->toDateString());
    }

    /** @return array<string, string> növbəti 12 ay + cari ay + əvvəlki 24 ay, yenidən köhnəyə */
    public static function monthOptions(): array
    {
        $months = ['', 'Yanvar', 'Fevral', 'Mart', 'Aprel', 'May', 'İyun', 'İyul', 'Avqust', 'Sentyabr', 'Oktyabr', 'Noyabr', 'Dekabr'];
        $options = [];
        $cursor = CarbonImmutable::today()->startOfMonth()->addMonths(12);

        for ($i = 0; $i < 37; $i++) {
            $options[$cursor->format('Y-m')] = $months[$cursor->month].' '.$cursor->year;
            $cursor = $cursor->subMonth();
        }

        return $options;
    }

    /** @return array<int, string> yalnız istifadəçinin görə bildiyi layihələrin müştəriləri */
    public static function clientOptions(): array
    {
        $clientIds = Project::query()
            ->whereIn('id', array_keys(static::projectOptions()))
            ->whereNotNull('client_id')
            ->pluck('client_id');

        return Client::query()
            ->whereIn('id', $clientIds)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /** Ödəniş üsulunun adı — yalnız ödənilmiş ödəniş üçün. */
    public static function methodLabel(Payment $payment): ?string
    {
        if ($payment->status !== PaymentStatus::Paid || blank($payment->method)) {
            return null;
        }

        return self::METHODS[$payment->method] ?? $payment->method;
    }

    /** @return array<string, string> */
    public static function methodOptions(?string $current = null): array
    {
        $options = self::METHODS;

        if (filled($current) && ! array_key_exists($current, $options)) {
            $options[$current] = $current;
        }

        return $options;
    }

    private static function statusValue(mixed $state): ?string
    {
        return $state instanceof PaymentStatus ? $state->value : $state;
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'project.name'];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPayments::route('/'),
            'create' => Pages\CreatePayment::route('/create'),
            'edit' => Pages\EditPayment::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return static::scopeToOwnProjects(parent::getEloquentQuery());
    }
}
