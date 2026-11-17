<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->string('asset_code', 30)->unique(); // auto generated, e.g. NPG-LAP-000231
            $table->string('asset_tag', 50)->nullable()->unique();
            $table->string('name', 150);
            $table->foreignId('device_category_id')->constrained()->restrictOnDelete();
            $table->string('brand', 100)->nullable();
            $table->string('model', 100)->nullable();
            $table->string('serial_number', 100)->nullable()->unique(); // multiple NULLs allowed
            $table->string('processor', 100)->nullable();
            $table->string('ram', 50)->nullable();
            $table->string('storage', 100)->nullable();
            $table->string('operating_system', 100)->nullable();
            $table->string('mac_address', 17)->nullable();
            $table->date('purchase_date')->nullable();
            $table->decimal('purchase_price', 14, 2)->nullable();
            $table->string('invoice_no', 50)->nullable();
            $table->date('warranty_start')->nullable();
            $table->date('warranty_end')->nullable()->index();
            $table->foreignId('supplier_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('location', 150)->nullable();
            $table->string('condition', 20)->default('new'); // App\Enums\DeviceCondition
            $table->string('status', 20)->default('available'); // App\Enums\DeviceStatus
            // Denormalized current holder; maintained only inside handover/takeover transactions.
            $table->foreignId('current_employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'unit_id', 'status']);
            $table->index(['device_category_id', 'status']);
        });

        // Stock of non-serialized items (Laptop Bag, Pen Drive, ...) per unit.
        Schema::create('item_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('device_category_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity_on_hand')->default(0);
            $table->unsignedInteger('reorder_level')->default(0);
            $table->timestamps();

            $table->unique(['unit_id', 'device_category_id']);
            $table->index('organization_id');
        });

        // Append-only ledger: every change to quantity_on_hand has a row here.
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_stock_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->string('type', 20); // App\Enums\StockMovementType
            $table->integer('quantity_change'); // signed
            $table->unsignedInteger('balance_after');
            $table->nullableMorphs('reference'); // handover / takeover / manual
            $table->string('remarks', 255)->nullable();
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['item_stock_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('item_stocks');
        Schema::dropIfExists('devices');
    }
};
