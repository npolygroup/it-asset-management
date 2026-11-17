<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Draft handovers need to remember the accessories chosen per device line
 * (charger, cable …) before any assignment exists. On completion they are
 * copied into device_assignment_accessories, which tracks returns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('handover_items', function (Blueprint $table) {
            $table->json('accessories')->nullable()->after('condition'); // {accessory_id: quantity}
        });
    }

    public function down(): void
    {
        Schema::table('handover_items', function (Blueprint $table) {
            $table->dropColumn('accessories');
        });
    }
};
