<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            // A financial record: nothing it points at may take it away.
            $table->foreignId('claim_id')->constrained('claims')->restrictOnDelete();
            $table->foreignId('estimate_id')->constrained('estimates')->restrictOnDelete();
            // Taken from the id inside the creating transaction, so it is null only until then.
            $table->string('invoice_number', 30)->nullable()->unique();
            $table->date('invoice_date');
            $table->string('status', 20)->default('draft');

            $table->string('bill_to_name');
            $table->text('bill_to_address');
            $table->string('bill_to_phone', 20)->nullable();
            $table->string('bill_to_email', 100)->nullable();

            // The claim as it stood when the invoice was last saved as a draft.
            $table->string('claim_number')->nullable();
            $table->string('policy_number')->nullable();
            $table->string('insurance_company')->nullable();
            $table->date('date_of_loss')->nullable();
            $table->string('type_of_loss')->nullable();

            $table->date('date_received')->nullable();
            $table->date('date_inspected')->nullable();
            $table->date('date_entered')->nullable();
            $table->string('price_list_code', 50)->nullable();
            $table->text('notes')->nullable();

            // Rates in basis points and money in cents: integer arithmetic only.
            $table->unsignedInteger('overhead_bps')->default(0);
            $table->unsignedInteger('profit_bps')->default(0);
            $table->unsignedInteger('tax_bps')->default(0);
            $table->bigInteger('subtotal_minor')->default(0);
            $table->bigInteger('overhead_minor')->default(0);
            $table->bigInteger('profit_minor')->default(0);
            $table->bigInteger('tax_minor')->default(0);
            $table->bigInteger('total_minor')->default(0);
            $table->bigInteger('amount_paid_minor')->default(0);
            $table->bigInteger('balance_due_minor')->default(0);

            $table->timestamp('sent_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index('claim_id');
            $table->index('estimate_id');
            $table->index('status');
            $table->index('invoice_date');
            $table->index('created_at');
            $table->index('created_by');
        });

        Schema::create('invoice_items', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order');
            $table->date('service_date')->nullable();
            $table->string('service_name');
            $table->text('description')->nullable();
            $table->string('unit', 20);
            $table->decimal('quantity', 12, 2);
            $table->bigInteger('rate_minor');
            $table->bigInteger('amount_minor');
            $table->boolean('taxable')->default(false);
            $table->timestamps();

            $table->index(['invoice_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
    }
};
