<?php

namespace App\Services\Finance;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\ProcurementItem;
use Illuminate\Support\Collection;

/**
 * Komplektasiya pozisiyasının dəyər göstəriciləri (TZ «Layihə naviqasiyası» §7):
 *
 *  1. Plan dəyəri — `procurement_items.total` (qiymət × miqdar + ehtiyat +
 *     çatdırılma). Mənbə: Komplektasiya.
 *  2. Faktiki ödəniş — pozisiyaya bağlanmış «Ödənilib» statuslu `Payment`
 *     qeydləri. Mənbə: Mühasibatlıq.
 *
 * «Sifariş dəyəri» (satınalma sifarişlərinin sətirləri) 2026-10-22-də «Satınalma»
 * modulu ilə birlikdə SİLİNİB: `orderedTotal()` həmişə `null`, `orderLinesFor()`
 * həmişə boş qaytarır — çağıran kod (köhnə komplektasiya cədvəli) sınmasın deyə
 * imzalar saxlanılıb.
 *
 * Bağlantı başqa layihənin pozisiyasına işarə edirsə, sayılmır — yad layihənin
 * göstəricisi dəyişməsin. Nüsxə layihə üzrə nəticəni yadda saxlayır (cədvəldə
 * N+1 olmasın); konteynerdə singleton DEYİL, köhnə rəqəm qalmasın.
 */
class ProcurementValueService
{
    /** @var array<int, Collection<int, Collection<int, Payment>>> */
    private array $payments = [];

    /**
     * @return array{planned: float, ordered: null, orders: list<never>, paid: float, payments: Collection<int, Payment>}
     */
    public function summary(ProcurementItem $item): array
    {
        return [
            'planned' => $this->plannedTotal($item),
            'ordered' => null,
            'orders' => [],
            'paid' => $this->paidTotal($item),
            'payments' => $this->paymentsFor($item),
        ];
    }

    public function plannedTotal(ProcurementItem $item): float
    {
        return round((float) $item->total, 2);
    }

    /** Satınalma modulu silinib — sifariş dəyəri yoxdur. */
    public function orderedTotal(ProcurementItem $item): ?float
    {
        return null;
    }

    /**
     * Satınalma modulu silinib — sifariş sətirləri yoxdur.
     *
     * @return list<never>
     */
    public function orderLinesFor(ProcurementItem $item): array
    {
        return [];
    }

    public function paidTotal(ProcurementItem $item): float
    {
        return round((float) $this->paymentsFor($item)
            ->filter(fn (Payment $payment) => $payment->status === PaymentStatus::Paid)
            ->sum('amount'), 2);
    }

    /** @return Collection<int, Payment> bütün bağlı ödəniş qeydləri (gözlənilən də daxil) */
    public function paymentsFor(ProcurementItem $item): Collection
    {
        if ($item->project_id === null) {
            return collect();
        }

        return $this->paymentsByItem((int) $item->project_id)->get($item->getKey(), collect());
    }

    /** @return Collection<int, Collection<int, Payment>> */
    private function paymentsByItem(int $projectId): Collection
    {
        return $this->payments[$projectId] ??= Payment::query()
            ->where('project_id', $projectId)
            ->whereNotNull('procurement_item_id')
            ->orderBy('id')
            ->get()
            ->groupBy('procurement_item_id');
    }
}
