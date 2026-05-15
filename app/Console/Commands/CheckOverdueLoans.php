<?php

namespace App\Console\Commands;

use App\Models\BookLoan;
use App\Models\Notification;
use Illuminate\Console\Command;

class CheckOverdueLoans extends Command
{
    protected $signature   = 'loans:check-overdue';
    protected $description = 'Check and update overdue book loans, send notifications';

    public function handle(): int
    {
        $this->info('🔍 Memeriksa peminjaman yang terlambat...');

        // 1. Update status menjadi overdue
        $overdueLoans = BookLoan::where('status', 'approved')
                                ->where('due_date', '<', today())
                                ->with('book')
                                ->get();

        $overdueCount = 0;
        foreach ($overdueLoans as $loan) {
            $loan->checkAndUpdateOverdue();
            Notification::loanOverdue($loan);
            $overdueCount++;
        }

        // 2. Kirim reminder untuk yang jatuh tempo besok
        $dueTomorrow = BookLoan::where('status', 'approved')
                               ->whereDate('due_date', today()->addDay())
                               ->with('book')
                               ->get();

        $reminderCount = 0;
        foreach ($dueTomorrow as $loan) {
            Notification::loanDueReminder($loan);
            $reminderCount++;
        }

        $this->info("✅ {$overdueCount} pinjaman diperbarui ke status overdue.");
        $this->info("🔔 {$reminderCount} reminder jatuh tempo dikirim.");

        return Command::SUCCESS;
    }
}
