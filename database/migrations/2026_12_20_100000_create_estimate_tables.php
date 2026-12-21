<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('estimates', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            // A financial record: nothing it points at may take it away.
            $table->foreignId('claim_id')->constrained('claims')->restrictOnDelete();
            $table->foreignId('parent_estimate_id')->nullable()->constrained('estimates')->restrictOnDelete();
            $table->unsignedInteger('sequence');
            $table->string('type', 20);
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('scope_sheet_revision')->nullable();
            // Rates in basis points and money in cents: integer arithmetic only.
            $table->unsignedInteger('overhead_bps')->default(0);
            $table->unsignedInteger('profit_bps')->default(0);
            $table->unsignedInteger('tax_bps')->default(0);
            $table->bigInteger('subtotal_minor')->default(0);
            $table->bigInteger('overhead_minor')->default(0);
            $table->bigInteger('profit_minor')->default(0);
            $table->bigInteger('tax_minor')->default(0);
            $table->bigInteger('total_minor')->default(0);
            $table->bigInteger('depreciation_minor')->default(0);
            $table->bigInteger('deductible_minor')->default(0);
            $table->text('notes')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->softDeletes();
            $table->timestamps();

            // Deleted estimates keep their number, so it is never issued twice.
            $table->unique(['claim_id', 'sequence']);
            $table->index('parent_estimate_id');
            $table->index('status');
            $table->index('created_at');
            $table->index('created_by');
            $table->index('decided_by');
        });

        Schema::create('estimate_items', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('estimate_id')->constrained('estimates')->cascadeOnDelete();
            // Where the line came from; its text and price are copied onto the line.
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('section', 100)->nullable();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('unit', 20);
            $table->decimal('quantity', 12, 2);
            $table->bigInteger('unit_price_minor');
            $table->bigInteger('amount_minor');
            $table->bigInteger('depreciation_minor')->default(0);
            $table->boolean('taxable')->default(false);
            $table->timestamps();

            $table->index(['estimate_id', 'position']);
            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('estimate_items');
        Schema::dropIfExists('estimates');
    }
};
