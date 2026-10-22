<?php

namespace App\Filament\Resources\RoleResource\Pages;

use App\Filament\Resources\RoleResource;
use App\Models\Role;
use App\Support\AccessMatrix;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            RoleResource::deleteAction(Actions\DeleteAction::make()),
        ];
    }

    /**
     * Rol yerində redaktə olunur (bir rol — bir sətir). Xüsusi rolun icazələri
     * dəyişəndə daşıyıcıların baza rolu yenidən çıxarılır, matris keşi silinir.
     */
    protected function handleRecordUpdate($record, array $data): Role
    {
        $record->update($data);
        $record->syncHolderBaseRoles();
        AccessMatrix::flushCache();

        return $record;
    }
}
