<?php

namespace App\Exports;

use App\Filament\Resources\PaymentResource;
use App\Models\Payment;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * «Ödənişlər» cədvəlinin Excel ixracı — ekranda nə süzülübsə, o ixrac olunur.
 * Status ekrandakı kimi tarixdən çıxarılır (`Payment::effectiveStatus()`).
 *
 * Mühasib üçün: məbləğ RƏQƏMDİR (Excel-də toplanır) və «# ##0.00» formatı ilə
 * göstərilir; tarixlər mətn yox, əsl Excel tarixidir (sıralanır, süzülür) —
 * əvvəl «d.m.Y» mətni idi və Excel tarixə görə düzgün sıralamırdı.
 */
class PaymentsExport implements FromCollection, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithMapping, WithStyles
{
    /** @param  Collection<int, Payment>  $payments */
    public function __construct(private readonly Collection $payments) {}

    public function collection(): Collection
    {
        return $this->payments;
    }

    public function headings(): array
    {
        return ['Layihə', 'Müştəri', 'Təyinat', 'Məbləğ (AZN)', 'Plan tarixi', 'Ödənilmə tarixi', 'Ödəniş üsulu', 'Status', 'Gecikmə (gün)'];
    }

    /** @param  Payment  $payment */
    public function map($payment): array
    {
        return [
            $payment->project?->name,
            $payment->project?->client?->name,
            $payment->title,
            round((float) $payment->amount, 2),
            self::excelDate($payment->due_date),
            self::excelDate($payment->paid_at),
            PaymentResource::methodLabel($payment),
            $payment->effectiveStatus()->label(),
            $payment->daysOverdue(),
        ];
    }

    /** @return array<string, string> */
    public function columnFormats(): array
    {
        return [
            'D' => '#,##0.00',
            'E' => 'dd.mm.yyyy',
            'F' => 'dd.mm.yyyy',
            'I' => '0',
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('A2');

        return [1 => ['font' => ['bold' => true]]];
    }

    private static function excelDate(?CarbonInterface $date): ?float
    {
        return $date === null ? null : (float) ExcelDate::dateTimeToExcel($date->copy()->startOfDay());
    }
}
