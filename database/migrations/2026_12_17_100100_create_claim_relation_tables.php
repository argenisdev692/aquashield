<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The tables that hang from a claim. `claim_services` is not ported: it points
 * at a `service_requests` table that does not exist yet.
 */
return new class extends Migration
{
    /** Generated PDF documents: who produced which file for which claim. */
    private const array DOCUMENT_TABLES = [
        'claim_public_adjusters' => ['public_adjuster_id', 'users'],
        'claim_agreement_alliances' => ['alliance_company_id', 'alliance_companies'],
        'claim_agreements' => null,
        'claim_agreement_fulls' => null,
    ];

    public function up(): void
    {
        Schema::create('claim_cause_of_loss', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('claim_id')->constrained('claims')->cascadeOnDelete();
            $table->foreignId('cause_of_loss_id')->constrained('cause_of_losses')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['claim_id', 'cause_of_loss_id']);
            $table->index('cause_of_loss_id');
        });

        Schema::create('claim_alliances', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('claim_id')->constrained('claims')->cascadeOnDelete();
            $table->foreignId('alliance_company_id')->constrained('alliance_companies')->restrictOnDelete();
            $table->date('assignment_date');
            $table->timestamps();

            $table->unique(['claim_id', 'alliance_company_id']);
            $table->index('alliance_company_id');
        });

        Schema::create('claim_customer_signatures', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            // A drawn signature is an image, far longer than the 2024 string column.
            $table->text('signature_data');
            $table->foreignId('claim_id')->constrained('claims')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('user_id_ref_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('claim_id');
        });

        Schema::create('docusign_claims', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('claim_id')->constrained('claims')->cascadeOnDelete();
            $table->string('envelope_id');
            $table->foreignId('generated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('claim_id');
            $table->index('envelope_id');
        });

        foreach (self::DOCUMENT_TABLES as $name => $party) {
            Schema::create($name, function (Blueprint $table) use ($name, $party): void {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
                $table->foreignId('claim_id')->constrained('claims')->cascadeOnDelete();

                if ($party !== null) {
                    $table->foreignId($party[0])->constrained($party[1])->restrictOnDelete();
                }

                // An adjuster is assigned first; a queued job writes the file afterwards.
                $table->string('full_pdf_path')->nullable($name === 'claim_public_adjusters');
                $table->timestamps();
                $table->softDeletes();

                $table->index('claim_id');
            });
        }

        // One public adjuster per claim at a time; earlier ones stay soft-deleted.
        DB::statement('CREATE UNIQUE INDEX claim_public_adjusters_one_active ON claim_public_adjusters (claim_id) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        foreach ([...array_keys(self::DOCUMENT_TABLES), 'docusign_claims', 'claim_customer_signatures', 'claim_alliances', 'claim_cause_of_loss'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
