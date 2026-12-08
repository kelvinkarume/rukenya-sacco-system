<?php

namespace App\Console\Commands;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Console\Command;

class LoanReminderCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'loan:reminder';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Notify members with outstanding loans about repayments';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        User::whereHas('loans', function ($query) {
            $query->where('status', 'active')
                ->whereHas('installments', function ($installments) {
                    $installments->whereDate('due_date', '<=', today())
                        ->whereColumn('paid_amount', '<', 'amount');
                });
        })->chunkById(100, function ($users) {
            foreach ($users as $user) {
                Notification::create([
                    'user_id' => $user->id,
                    'title' => 'Loan Payment Reminder',
                    'message' => 'One or more loan installments are due or overdue. Please review your loan schedule.',
                    'type' => 'loan_reminder',
                ]);
            }
        });

        return self::SUCCESS;
    }
}
