<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(config('permission.table_names.roles'), function (Blueprint $table) {
            $table->string('label', 100)->after('name');
            $table->string('description', 255)->nullable()->after('label');
            // Rank used to prevent privilege escalation: a user can only manage roles below their own level.
            $table->unsignedTinyInteger('level')->default(10)->after('description');
            $table->boolean('is_system')->default(false)->after('level');
        });

        Schema::table(config('permission.table_names.permissions'), function (Blueprint $table) {
            $table->string('group', 50)->after('name');
            $table->string('label', 150)->after('group');
        });
    }

    public function down(): void
    {
        Schema::table(config('permission.table_names.roles'), function (Blueprint $table) {
            $table->dropColumn(['label', 'description', 'level', 'is_system']);
        });

        Schema::table(config('permission.table_names.permissions'), function (Blueprint $table) {
            $table->dropColumn(['group', 'label']);
        });
    }
};
