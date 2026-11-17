<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('handovers', function (Blueprint $table) {
            $table->id();
            $table->string('reference_no', 30)->unique(); // HO-2026-000014
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            // Employee details as printed on the form at handover time.
            $table->json('employee_snapshot');
            $table->date('handover_date');
            $table->string('status', 20)->default('draft'); // App\Enums\TransactionStatus
            $table->foreignId('handed_over_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'unit_id', 'status']);
            $table->index('handover_date');
        });

        Schema::create('handover_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('handover_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->foreignId('device_category_id')->constrained()->restrictOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('description', 255)->nullable(); // "Product Description" / configuration
            $table->string('model_name', 100)->nullable();
            $table->string('serial_number', 100)->nullable();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->string('condition', 20)->nullable();
            $table->string('remarks', 255)->nullable();
            $table->timestamps();

            $table->unique(['handover_id', 'line_no']);
            $table->unique(['handover_id', 'device_id']);
        });

        Schema::create('device_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->nullable()->constrained()->restrictOnDelete(); // null = quantity item
            $table->foreignId('device_category_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('handover_id')->constrained()->restrictOnDelete();
            $table->foreignId('handover_item_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->date('assigned_at');
            $table->date('returned_at')->nullable();
            $table->string('status', 20)->default('active'); // App\Enums\AssignmentStatus
            $table->timestamps();

            $table->index(['employee_id', 'status']);
            $table->index(['device_id', 'assigned_at']);
            $table->index(['organization_id', 'unit_id', 'status']);
        });

        // Business Rule 1 enforced by the database: at most one open assignment per device.
        // CASE (not IF) so the expression is portable to MySQL 8, MariaDB and SQLite.
        DB::statement('ALTER TABLE device_assignments ADD COLUMN active_device_id BIGINT UNSIGNED
            AS (CASE WHEN returned_at IS NULL THEN device_id ELSE NULL END) STORED');
        DB::statement('ALTER TABLE device_assignments ADD UNIQUE INDEX device_assignments_active_device_unique (active_device_id)');

        Schema::create('device_assignment_accessories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_accessory_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->unsignedSmallInteger('returned_quantity')->default(0);
            $table->unsignedSmallInteger('missing_quantity')->default(0);
            $table->string('remarks', 255)->nullable();
            $table->timestamps();

            $table->unique(['device_assignment_id', 'device_accessory_id'], 'assignment_accessory_unique');
        });

        Schema::create('takeovers', function (Blueprint $table) {
            $table->id();
            $table->string('reference_no', 30)->unique(); // TO-2026-000003
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->json('employee_snapshot');
            $table->date('takeover_date');
            $table->string('reason', 20); // App\Enums\TakeoverReason
            $table->string('status', 20)->default('draft');
            $table->foreignId('taken_over_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'unit_id', 'status']);
            $table->index('takeover_date');
        });

        Schema::create('takeover_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('takeover_id')->constrained()->cascadeOnDelete();
            // Business Rule 15: an assignment can be closed by exactly one takeover.
            $table->foreignId('device_assignment_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('quantity_returned')->default(1);
            $table->string('return_condition', 20); // App\Enums\ReturnCondition
            $table->text('damage_details')->nullable();
            $table->boolean('needs_repair')->default(false);
            $table->string('resulting_status', 20)->nullable(); // device status after takeover
            $table->string('remarks', 255)->nullable();
            $table->timestamps();
        });

        Schema::table('device_assignments', function (Blueprint $table) {
            $table->foreignId('takeover_item_id')->nullable()->unique()->after('handover_item_id')
                ->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('device_assignments', function (Blueprint $table) {
            $table->dropForeign(['takeover_item_id']);
        });
        Schema::dropIfExists('takeover_items');
        Schema::dropIfExists('takeovers');
        Schema::dropIfExists('device_assignment_accessories');
        Schema::dropIfExists('device_assignments');
        Schema::dropIfExists('handover_items');
        Schema::dropIfExists('handovers');
    }
};
