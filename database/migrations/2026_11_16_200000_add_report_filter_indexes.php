<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7 performance pass: indexes for filters that run without an
 * organization/unit prefix (Super Admin's consolidated view) or on date
 * columns used only by reports. Additive only; no data is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->index('status');
            $table->index('purchase_date');
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->index(['status', 'end_date']); // resignation clearance report
        });

        Schema::table('device_maintenance', function (Blueprint $table) {
            $table->index('sent_at');
        });

        Schema::table('asset_histories', function (Blueprint $table) {
            $table->index('occurred_at');
        });
    }

    public function down(): void
    {
        Schema::table('asset_histories', fn (Blueprint $table) => $table->dropIndex(['occurred_at']));
        Schema::table('device_maintenance', fn (Blueprint $table) => $table->dropIndex(['sent_at']));
        Schema::table('employees', fn (Blueprint $table) => $table->dropIndex(['status', 'end_date']));
        Schema::table('devices', function (Blueprint $table) {
            $table->dropIndex(['purchase_date']);
            $table->dropIndex(['status']);
        });
    }
};
