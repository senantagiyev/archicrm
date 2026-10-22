<?php

namespace App\Filament\Resources\InvoiceResource\Pages;

use App\Enums\InvoiceStatus;
use App\Filament\Resources\InvoiceResource;
use App\Models\Invoice;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListInvoices extends ListRecords
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Yeni hesab-faktura'),
        ];
    }

    /** Faktura ilə ödəniş arasındakı fərq mühasib üçün açıq yazılır. */
    public function getSubheading(): ?string
    {
        return 'Hesab-faktura müştəriyə verilən sənəddir. Pulun daxil olması «Ödənişlər» bölməsində qeyd olunur — '
            .'Maliyyə icmalı, borc və gecikmələr yalnız ödənişlərdən hesablanır.';
    }

    public function getTabs(): array
    {
        // Resurs sorğusu ilə (ExpenseResource-dakı kimi): `Invoice::query()` «yalnız
        // öz layihələri» süzgəcindən yan keçirdi və menecer görmədiyi fakturaların
        // sayını nişanlarda görürdü.
        $counts = static::getResource()::getEloquentQuery()
            ->selectRaw('status, count(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status');

        $tabs = [
            'all' => Tab::make('Hamısı')->badge($counts->sum()),
        ];

        foreach (InvoiceStatus::cases() as $status) {
            $tabs[$status->value] = Tab::make($status->label())
                ->badge($counts[$status->value] ?? 0)
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status->value));
        }

        return $tabs;
    }
}
