<?php

namespace App\Filament\Resources\RoleResource\Pages;

use App\Filament\Resources\RoleResource;
use App\Models\Role;
use App\Support\AccessMatrix;
use Filament\Resources\Pages\CreateRecord;

class CreateRole extends CreateRecord
{
    protected static string $resource = RoleResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['is_system'] = false;
        // Açar formada yoxdur — addan yaranır, əsas rolların açarlarını tutmur.
        $data['key'] = Role::generateKey((string) ($data['name'] ?? ''));

        return $data;
    }

    protected function afterCreate(): void
    {
        AccessMatrix::flushCache();
    }
}
