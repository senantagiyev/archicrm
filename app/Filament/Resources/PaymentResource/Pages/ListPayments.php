<?php

namespace App\Filament\Resources\PaymentResource\Pages;

use App\Enums\PaymentStatus;
use App\Exports\PaymentsExport;
use App\Filament\Resources\PaymentResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ListPayments extends ListRecords
{
    protected static string $resource = PaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('exportExcel')
                ->label('Excel-ə ixrac')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn (): BinaryFileResponse => $this->exportExcel()),
            Actions\CreateAction::make()->label('Ödəniş əlavə et'),
        ];
    }

    /** Ekrandakı süzgəc, axtarış, tab və sıralama ilə eyni sətirlər. */
    public function exportExcel(): BinaryFileResponse
    {
        $payments = $this->getFilteredSortedTableQuery()
            ->with(['project' => fn ($q) => $q->withTrashed()->with('client')])
            ->get();

        return Excel::download(new PaymentsExport($payments), 'odenisler-'.now()->format('Y-m-d').'.xlsx');
    }

    /**
     * Status tabları ekrandakı (tarixdən çıxarılan) statusa görə süzür —
     * `PaymentResource::whereEffectiveStatus()`. Say nişanları resurs sorğusundan
     * gəlir, yəni istifadəçinin görmədiyi ödəniş sayılmır; silinmiş layihələrin
     * ödənişləri də (cədvəlin defolt süzgəci və Maliyyə icmalı kimi) sayılmır.
     */
    public function getTabs(): array
    {
        $base = fn (): Builder => PaymentResource::withoutDeletedProjects(static::getResource()::getEloquentQuery());

        $tabs = ['all' => Tab::make('Hamısı')->badge($base()->count())];

        foreach ([PaymentStatus::Overdue, PaymentStatus::Pending, PaymentStatus::Paid] as $status) {
            $tabs[$status->value] = Tab::make($status->label())
                ->badge(PaymentResource::whereEffectiveStatus($base(), $status->value)->count())
                ->badgeColor($status->color())
                ->modifyQueryUsing(fn (Builder $query) => PaymentResource::whereEffectiveStatus($query, $status->value));
        }

        return $tabs;
    }
}
