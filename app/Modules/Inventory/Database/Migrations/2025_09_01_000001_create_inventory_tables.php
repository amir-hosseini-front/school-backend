<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_locations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('kind', 12)->default('room'); // building | room | storage
            $t->unsignedBigInteger('parent_id')->nullable();
            $t->string('notes', 300)->nullable();
            $t->timestamps();
        });

        Schema::create('assets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('code', 40);
            $t->string('name', 150);
            $t->string('category', 60)->nullable();
            $t->foreignId('location_id')->nullable()->constrained('inventory_locations')->nullOnDelete();
            $t->string('status', 12)->default('available'); // available | assigned | repair | retired | lost
            $t->date('purchase_date')->nullable();
            $t->decimal('purchase_cost', 14, 0)->default(0);
            $t->string('supplier', 150)->nullable();
            $t->string('serial_no', 80)->nullable();
            $t->date('warranty_expires_on')->nullable();
            $t->unsignedTinyInteger('useful_life_years')->nullable();
            $t->decimal('salvage_value', 14, 0)->default(0);
            $t->foreignId('assigned_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $t->string('notes', 500)->nullable();
            $t->timestamps();

            $t->unique(['school_id', 'code']);
            $t->index(['school_id', 'status']);
        });

        Schema::create('asset_handovers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $t->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $t->dateTime('handed_at');
            $t->dateTime('returned_at')->nullable();
            $t->string('condition_note', 300)->nullable();
            $t->foreignId('handed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('maintenance_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $t->string('title', 150);
            $t->text('description')->nullable();
            $t->string('priority', 10)->default('normal'); // low | normal | high | urgent
            $t->string('status', 12)->default('open'); // open | in_progress | done | cancelled
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->decimal('cost', 14, 0)->default(0);
            $t->date('resolved_on')->nullable();
            $t->string('resolution_note', 500)->nullable();
            $t->timestamps();

            $t->index(['school_id', 'status']);
        });

        Schema::create('stock_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('name', 150);
            $t->string('sku', 40)->nullable();
            $t->string('unit', 20)->default('عدد');
            $t->decimal('quantity', 12, 2)->default(0);
            $t->decimal('min_stock', 12, 2)->default(0);
            $t->decimal('unit_cost', 14, 0)->default(0);
            $t->foreignId('location_id')->nullable()->constrained('inventory_locations')->nullOnDelete();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained('stock_items')->cascadeOnDelete();
            $t->string('type', 8); // in | out | adjust
            $t->decimal('qty', 12, 2);
            $t->decimal('unit_cost', 14, 0)->default(0);
            $t->decimal('balance_after', 12, 2);
            $t->string('reason', 200)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('purchase_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('title', 150);
            $t->text('reason')->nullable();
            $t->string('status', 10)->default('pending'); // pending | approved | rejected | ordered | received
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->decimal('total_estimate', 14, 0)->default(0);
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('decided_at')->nullable();
            $t->string('decision_note', 300)->nullable();
            $t->string('supplier', 150)->nullable();
            $t->dateTime('ordered_at')->nullable();
            $t->dateTime('received_at')->nullable();
            $t->timestamps();

            $t->index(['school_id', 'status']);
        });

        Schema::create('purchase_request_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('request_id')->constrained('purchase_requests')->cascadeOnDelete();
            $t->string('description', 200);
            $t->decimal('qty', 12, 2)->default(1);
            $t->decimal('unit_cost', 14, 0)->default(0);
            $t->foreignId('stock_item_id')->nullable()->constrained('stock_items')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['purchase_request_items', 'purchase_requests', 'stock_movements', 'stock_items', 'maintenance_requests', 'asset_handovers', 'assets', 'inventory_locations'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
