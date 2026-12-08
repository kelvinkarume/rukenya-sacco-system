<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('savings', function (Blueprint $table) {
            $table->string('mpesa_receipt_number')->nullable()->unique()->after('checkout_request_id');
        });

        Schema::table('loans', function (Blueprint $table) {
            $table->string('disbursement_receipt_number')->nullable()->unique()->after('disbursement_request_id');
        });
    }

    public function down(): void
    {
        Schema::table('savings', function (Blueprint $table) {
            $table->dropUnique(['mpesa_receipt_number']);
            $table->dropColumn('mpesa_receipt_number');
        });

        Schema::table('loans', function (Blueprint $table) {
            $table->dropUnique(['disbursement_receipt_number']);
            $table->dropColumn('disbursement_receipt_number');
        });
    }
};
