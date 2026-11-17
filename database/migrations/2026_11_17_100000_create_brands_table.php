<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brand becomes a Setup master list. Existing free-text devices.brand values are
 * copied into `brands` (case-insensitive de-dupe) and linked via devices.brand_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->foreignId('brand_id')->nullable()->after('device_category_id')->constrained('brands')->nullOnDelete();
        });

        $names = DB::table('devices')->whereNotNull('brand')->where('brand', '!=', '')->pluck('brand')
            ->map(fn ($b) => trim($b))->filter()
            ->unique(fn ($b) => mb_strtolower($b))->values();

        $now = now();
        foreach ($names as $name) {
            $id = DB::table('brands')->insertGetId(['name' => $name, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('devices')->whereRaw('LOWER(TRIM(brand)) = ?', [mb_strtolower($name)])->update(['brand_id' => $id]);
        }

        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn('brand');
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->string('brand', 100)->nullable()->after('device_category_id');
        });

        foreach (DB::table('brands')->pluck('name', 'id') as $id => $name) {
            DB::table('devices')->where('brand_id', $id)->update(['brand' => $name]);
        }

        Schema::table('devices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('brand_id');
        });

        Schema::dropIfExists('brands');
    }
};
