<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Support\AccessMatrix;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()->requiresConfirmation(),
        ];
    }

    /** Seçilmiş roldan baza rolu (`users.role`) çıxarılır. */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return UserResource::applyRole($data);
    }

    protected function afterSave(): void
    {
        AccessMatrix::flushCache();
    }
}
