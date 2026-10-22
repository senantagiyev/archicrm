<?php

namespace App\Models\Supervision;

use Illuminate\Database\Eloquent\Builder;

/**
 * `uid` hesablanmış sütundur (UNION-un ifadəsi). SQLite-da belə sütunun tipi
 * (affinity) yoxdur və `3 = '3'` müqayisəsi FALSE olur — Filament isə sətir
 * açarını həmişə sətir kimi ötürür. Açar burada tam ədədə çevrilir.
 *
 * @extends Builder<SupervisionEntry>
 */
class SupervisionEntryBuilder extends Builder
{
    public function whereKey($id)
    {
        return parent::whereKey($this->normalizeKey($id));
    }

    public function whereKeyNot($id)
    {
        return parent::whereKeyNot($this->normalizeKey($id));
    }

    private function normalizeKey(mixed $id): mixed
    {
        if (is_array($id) || $id instanceof \Traversable) {
            return collect($id)->map(fn ($value) => is_numeric($value) ? (int) $value : $value)->all();
        }

        return is_numeric($id) ? (int) $id : $id;
    }
}
