<?php

namespace App\Support;

/**
 * Pul məbləğinin YEGANƏ ekran formatı (mühasib üçün, sahibkarın 12-ci bəndi):
 * «12 500 ₼», qəpik varsa «12 500.50 ₼».
 *
 *  - minliklər boşluqla ayrılır, onluq ayırıcı nöqtədir;
 *  - tam məbləğdə qəpik yazılmır, qəpik varsa həmişə iki rəqəm;
 *  - mənfi məbləğ «−1 200 ₼» (tipoqrafik mənfi işarəsi).
 *
 * Əvvəl eyni rəqəm üç cür görünürdü: Dashboard «12 500 ₼», Maliyyə icmalı
 * «12 500.00 ₼», Filament cədvəlləri (`->money('AZN')`, az lokalı) «12.500,00 ₼»
 * — mühasib eyni məbləği müxtəlif ekranlarda tutuşdura bilmirdi. Dashboard-un
 * öz formatı (`Dashboard::money()`) bu qaydanın eynisidir.
 */
final class Money
{
    public static function format(float|int|string|null $amount, ?string $currency = 'AZN'): string
    {
        $value = round((float) $amount, 2);
        $decimals = abs($value - round($value)) < 0.005 ? 0 : 2;
        $number = number_format(abs($value), $decimals, '.', ' ');
        $sign = $value < 0 ? '−' : '';
        $symbol = blank($currency) || strtoupper((string) $currency) === 'AZN' ? '₼' : strtoupper((string) $currency);

        return $sign.$number.' '.$symbol;
    }
}
