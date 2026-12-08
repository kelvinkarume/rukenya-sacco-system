<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable()->after('disbursed_at');
        });

        DB::table('loans')
            ->where('status', 'completed')
            ->whereNull('completed_at')
            ->whereExists(function ($query) {
                $query->selectRaw('1')
                    ->from('loan_payments')
                    ->whereColumn('loan_payments.loan_id', 'loans.id')
                    ->where('loan_payments.status', 'completed');
            })
            ->update([
                'completed_at' => DB::raw("(
                    SELECT MAX(COALESCE(confirmed_at, created_at))
                    FROM loan_payments
                    WHERE loan_payments.loan_id = loans.id
                    AND loan_payments.status = 'completed'
                )"),
            ]);
    }

    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropColumn('completed_at');
        });
    }
};
