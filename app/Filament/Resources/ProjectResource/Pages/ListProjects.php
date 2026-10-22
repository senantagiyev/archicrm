<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Filament\Resources\ClientResource;
use App\Filament\Resources\ProjectResource;
use App\Models\Client;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListProjects extends ListRecords
{
    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Müştərilər «Layihələr» modulunun içindədir (bənd 1) — siyahıya
            // layihələrdən bir kliklə keçid.
            Actions\Action::make('clients')
                ->label('Müştərilər')
                ->icon('heroicon-o-users')
                ->color('gray')
                ->url(fn (): string => ClientResource::getUrl('index'))
                ->visible(fn (): bool => (bool) auth()->user()?->can('viewAny', Client::class)),
            Actions\CreateAction::make()->label('Yeni layihə'),
        ];
    }
}
