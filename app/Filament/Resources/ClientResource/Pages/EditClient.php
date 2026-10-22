<?php

namespace App\Filament\Resources\ClientResource\Pages;

use App\Filament\Resources\ClientResource;
use App\Filament\Resources\ClientResource\Concerns\SyncsPortalPassword;
use App\Filament\Resources\ProjectResource;
use App\Models\Project;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditClient extends EditRecord
{
    use SyncsPortalPassword;

    protected static string $resource = ClientResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('createProject')
                ->label('Layihə yarat')
                ->icon('heroicon-o-plus')
                ->color('primary')
                ->url(fn () => ProjectResource::getUrl('create', ['client' => $this->record->id]))
                ->visible(fn (): bool => (bool) auth()->user()?->can('create', Project::class)),
            ClientResource::configureDeleteAction(Actions\DeleteAction::make()),
        ];
    }

    protected function afterSave(): void
    {
        $this->syncPortalPassword();
    }
}
