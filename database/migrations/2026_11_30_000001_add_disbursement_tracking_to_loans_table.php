<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->string('disbursement_status')->default('not_started')->after('status');
            $table->string('disbursement_request_id')->nullable()->unique()->after('disbursement_status');
        });
    }

    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropUnique(['disbursement_request_id']);
            $table->dropColumn(['disbursement_status', 'disbursement_request_id']);
        });
    }
};
