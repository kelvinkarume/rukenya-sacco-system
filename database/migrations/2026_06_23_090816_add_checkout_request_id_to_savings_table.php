<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('savings', function (Blueprint $blueprint) {
            // Add unique nullable string column to track M-Pesa push IDs
            $blueprint->string('checkout_request_id')->nullable()->unique()->after('id');
            
            // Ensure status column defaults to pending if it doesn't exist or modify it
            $blueprint->string('status')->default('pending')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('savings', function (Blueprint $blueprint) {
            $blueprint->dropColumn('checkout_request_id');
        });
    }
};