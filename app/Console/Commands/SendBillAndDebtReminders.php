<?php

namespace App\Console\Commands;

use App\Models\AppNotification;
use App\Models\BillReminder;
use App\Models\Debt;
use App\Services\FcmNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SendBillAndDebtReminders extends Command
{
    protected $signature = 'finance:send-bill-reminders';

    protected $description = 'Send due reminders for pending bill reminders and unpaid debts/receivables';

    public function handle(FcmNotificationService $fcmService): int
    {
        $today = Carbon::today();
        $sentCount = 0;

        // 1. Pending bill reminders within remind_days_before..overdue
        $bills = BillReminder::with('user')
            ->where('status', BillReminder::STATUS_PENDING)
            ->get();

        foreach ($bills as $bill) {
            if (! $bill->user || ! $bill->user->is_active) {
                continue;
            }

            $due = Carbon::parse($bill->due_date);
            $notifyFrom = $due->copy()->subDays((int) $bill->remind_days_before);

            if ($today->lt($notifyFrom)) {
                continue;
            }

            if ($bill->last_notified_at && Carbon::parse($bill->last_notified_at)->isSameDay($today)) {
                continue;
            }

            $daysLeft = $today->diffInDays($due, false);
            $timingLabel = match (true) {
                $daysLeft < 0 => 'Terlambat '.abs($daysLeft).' hari',
                $daysLeft === 0 => 'Jatuh tempo HARI INI',
                default => "Jatuh tempo H-{$daysLeft}",
            };

            $amountStr = 'Rp '.number_format($bill->amount, 0, ',', '.');
            $fcmService->sendToUser(
                user: $bill->user,
                type: 'bill_reminder',
                title: "Pengingat Tagihan: {$bill->title}",
                body: "{$timingLabel} ({$due->format('d M Y')}) • Nominal {$amountStr}.",
                data: ['bill_reminder_id' => $bill->id, 'due_date' => $due->toDateString()],
            );

            $bill->update(['last_notified_at' => now()]);
            $sentCount++;
        }

        // 2. Unpaid debts & receivables due within 3 days or overdue
        $debts = Debt::with('user')
            ->where('status', Debt::STATUS_UNPAID)
            ->whereDate('due_date', '<=', $today->copy()->addDays(3)->toDateString())
            ->get();

        foreach ($debts as $debt) {
            if (! $debt->user || ! $debt->user->is_active) {
                continue;
            }

            $alreadyNotifiedToday = AppNotification::where('user_id', $debt->user_id)
                ->where('type', 'debt_reminder')
                ->whereDate('created_at', $today->toDateString())
                ->where('data->debt_id', $debt->id)
                ->exists();

            if ($alreadyNotifiedToday) {
                continue;
            }

            $due = Carbon::parse($debt->due_date);
            $kindLabel = $debt->type === Debt::TYPE_DEBT ? 'Utang ke' : 'Piutang dari';
            $amountStr = 'Rp '.number_format($debt->amount, 0, ',', '.');

            $fcmService->sendToUser(
                user: $debt->user,
                type: 'debt_reminder',
                title: "Jatuh Tempo {$kindLabel} {$debt->party_name}",
                body: "Nominal {$amountStr} jatuh tempo pada {$due->format('d M Y')}.",
                data: ['debt_id' => $debt->id, 'debt_type' => $debt->type],
            );

            $sentCount++;
        }

        $this->info("Dispatched {$sentCount} reminder notification(s).");

        return self::SUCCESS;
    }
}
