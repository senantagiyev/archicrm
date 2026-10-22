<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Enums\PaymentStatus;
use App\Filament\Resources\PaymentResource;
use App\Models\Payment;
use Filament\Actions;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Köhnə layihə tabı. Ödənişlər artıq «Maliyyə → Ödənişlər»-dədir
 * (`PaymentResource`); forma, cədvəl, süzgəc və cəmlər oradan gəlir ki, iki
 * nüsxə bir-birindən ayrılmasın.
 */
class PaymentsRelationManager extends RelationManager
{
    protected static bool $isLazy = false;

    protected static string $relationship = 'payments';

    protected static ?string $title = 'Ödənişlər';

    protected static ?string $modelLabel = 'Ödəniş';

    public function form(Schema $form): Schema
    {
        return $form->schema(PaymentResource::formFields(withProject: false))->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns(PaymentResource::tableColumns(withProject: false))
            ->defaultSort(fn (Builder $query): Builder => PaymentResource::accountantOrder($query))
            ->recordClasses(fn (Payment $record) => $record->effectiveStatus() === PaymentStatus::Overdue
                ? 'bg-red-50 dark:bg-red-950/30'
                : null)
            ->filters(PaymentResource::tableFilters(withProject: false))
            ->headerActions([
                Actions\CreateAction::make()->label('Ödəniş əlavə et'),
            ])
            ->actions(PaymentResource::tableActions(inRelationManager: true));
    }
}
