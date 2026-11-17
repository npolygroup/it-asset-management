<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_maintenance', function (Blueprint $table) {
            $table->id();
            $table->string('reference_no', 30)->unique(); // MT-2026-000005
            $table->foreignId('device_id')->constrained()->restrictOnDelete();
            $table->foreignId('takeover_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->text('issue');
            $table->foreignId('supplier_id')->nullable()->constrained()->restrictOnDelete(); // repair vendor
            $table->date('sent_at')->nullable();
            $table->date('expected_return_at')->nullable();
            $table->date('completed_at')->nullable();
            $table->decimal('cost', 14, 2)->nullable();
            $table->string('status', 20)->default('open'); // App\Enums\MaintenanceStatus
            $table->string('status_before', 20); // device status to restore if cancelled
            $table->text('resolution')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'unit_id', 'status']);
            $table->index(['device_id', 'status']);
        });

        // Append-only lifecycle ledger of every device.
        Schema::create('asset_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->restrictOnDelete();
            $table->string('event', 30); // App\Enums\AssetEvent
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->foreignId('employee_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->nullableMorphs('reference');
            $table->string('description', 255);
            $table->json('meta')->nullable();
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('occurred_at')->useCurrent();

            $table->index(['device_id', 'occurred_at']);
            $table->index(['organization_id', 'unit_id', 'occurred_at']);
        });

        // Polymorphic file store (device image, invoice, signed handover copy, damage photos).
        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->morphs('attachable');
            $table->string('category', 20); // App\Enums\AttachmentCategory
            $table->string('disk', 20)->default('local');
            $table->string('path', 255);
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete(); // null = global
            $table->string('group', 50);
            $table->string('key', 100);
            $table->text('value')->nullable();
            $table->string('type', 10)->default('string'); // string|bool|int|json
            $table->boolean('is_encrypted')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'key']);
        });

        // Gap-tolerant but duplicate-proof reference numbers (row locked inside the calling transaction).
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 20); // asset|handover|takeover|maintenance
            $table->string('prefix', 20);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('next_number')->default(1);
            $table->timestamps();

            $table->unique(['organization_id', 'type', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('asset_histories');
        Schema::dropIfExists('device_maintenance');
    }
};
