<?php

namespace App\Console\Commands;

use App\Enums\PaymentStatus;
use App\Enums\StaffRole;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentOverdue;
use Illuminate\Console\Command;

class MarkOverduePayments extends Command
{
    protected $signature = 'payments:mark-overdue';

    protected $description = 'Plan tarixi keçmiş ödənişləri "Gecikib" statusuna keçirir və mühasib/sahibkara bildiriş göndərir';

    public function handle(): int
    {
        $payments = Payment::query()
            ->where('status', PaymentStatus::Pending->value)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', today())
            ->whereHas('project')
            ->with('project')
            ->get();

        $recipients = User::query()
            ->where('is_active', true)
            ->whereIn('role', [StaffRole::Owner->value, StaffRole::Accountant->value])
            ->get();

        foreach ($payments as $payment) {
            $payment->update(['status' => PaymentStatus::Overdue]);

            foreach ($recipients as $user) {
                $user->notify(new PaymentOverdue($payment));
            }
        }

        // Tərs istiqamət: «Gecikib» qalmış, amma son tarixi artıq keçməmiş (və ya
        // silinmiş) ödənişlər «Gözlənilir»ə qayıdır. Model bunu hər saxlanmada
        // edir (`Payment::syncStatusWithDates()`); bu keçid modeldən yan keçən
        // yazılar (birbaşa SQL, köhnə məlumat) üçün təhlükəsizlik toridir.
        $recovered = 0;

        Payment::query()
            ->where('status', PaymentStatus::Overdue->value)
            ->where(fn ($query) => $query->whereNull('due_date')->orWhereDate('due_date', '>=', today()))
            ->each(function (Payment $payment) use (&$recovered): void {
                $payment->update(['status' => PaymentStatus::Pending]);
                $recovered++;
            });

        $this->info($payments->count().' ödəniş "Gecikib" statusuna keçirildi.');

        if ($recovered > 0) {
            $this->info($recovered.' ödəniş yenidən "Gözlənilir" statusuna qaytarıldı.');
        }

        return self::SUCCESS;
    }
}
