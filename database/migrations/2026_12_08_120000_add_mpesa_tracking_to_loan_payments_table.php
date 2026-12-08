<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loan_payments', function (Blueprint $table) {
            $table->string('status')->default('pending_review')->after('method');
            $table->string('checkout_request_id')->nullable()->unique()->after('status');
            $table->string('mpesa_receipt_number')->nullable()->unique()->after('checkout_request_id');
            $table->timestamp('confirmed_at')->nullable()->after('mpesa_receipt_number');
        });
    }

    public function down(): void
    {
        Schema::table('loan_payments', function (Blueprint $table) {
            $table->dropUnique(['checkout_request_id']);
            $table->dropUnique(['mpesa_receipt_number']);
            $table->dropColumn(['status', 'checkout_request_id', 'mpesa_receipt_number', 'confirmed_at']);
        });
    }
};
