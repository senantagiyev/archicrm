<?php

namespace App\Enums;

/**
 * Ofis xərclərinin kateqoriyaları. İlk altı (icarə … marketinq) 2026-10-22-də
 * xərclər ofis xərcinə çevriləndə əlavə olunub; köhnə dəyərlər mövcud sətirlər
 * üçün saxlanılır (enum dəyəri silinsə, köhnə sətir oxunmaz).
 */
enum ExpenseCategory: string
{
    case Rent = 'rent';
    case Utilities = 'utilities';
    case Salary = 'salary';
    case Tax = 'tax';
    case Office = 'office';
    case Marketing = 'marketing';
    case Supplier = 'supplier';
    case Contractor = 'contractor';
    case Transport = 'transport';
    case Printing = 'printing';
    case Site = 'site';
    case Travel = 'travel';
    case Software = 'software';
    case Material = 'material';
    case Labor = 'labor';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Rent => 'İcarə',
            self::Utilities => 'Kommunal xidmətlər',
            self::Salary => 'Əmək haqqı',
            self::Tax => 'Vergi və rüsumlar',
            self::Office => 'Ofis ləvazimatı',
            self::Marketing => 'Marketinq',
            self::Supplier => 'Təchizatçı',
            self::Contractor => 'Podratçı',
            self::Transport => 'Nəqliyyat',
            self::Printing => 'Çap',
            self::Site => 'Obyekt',
            self::Travel => 'Ezamiyyət',
            self::Software => 'Proqram təminatı',
            self::Material => 'Material',
            self::Labor => 'İşçi qüvvəsi',
            self::Other => 'Digər',
        };
    }
}
