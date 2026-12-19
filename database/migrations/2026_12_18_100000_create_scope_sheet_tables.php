<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The scope sheet of a claim and what hangs from it. Replaces the 2024 tables:
 * one sheet per claim is a unique index, the users who wrote it are not
 * cascaded away, and `revision` says whether the printed PDF is current.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scope_sheets', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('claim_id')->unique()->constrained('claims')->cascadeOnDelete();
            $table->string('scope_sheet_description')->nullable();
            $table->foreignId('generated_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });

        Schema::create('scope_sheet_presentations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('scope_sheet_id')->constrained('scope_sheets')->cascadeOnDelete();
            $table->string('photo_type', 20);
            $table->string('photo_path');
            $table->unsignedSmallInteger('photo_order');
            $table->timestamps();

            $table->index(['scope_sheet_id', 'photo_type', 'photo_order']);
        });

        Schema::create('scope_sheet_zones', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('scope_sheet_id')->constrained('scope_sheets')->cascadeOnDelete();
            $table->foreignId('zone_id')->constrained('zones')->restrictOnDelete();
            $table->unsignedSmallInteger('zone_order');
            $table->text('zone_notes')->nullable();
            $table->timestamps();

            $table->index(['scope_sheet_id', 'zone_order']);
            $table->index('zone_id');
        });

        Schema::create('scope_sheet_zone_photos', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('scope_sheet_zone_id')->constrained('scope_sheet_zones')->cascadeOnDelete();
            $table->string('photo_path');
            $table->unsignedSmallInteger('photo_order');
            $table->timestamps();

            $table->index(['scope_sheet_zone_id', 'photo_order']);
        });

        Schema::create('scope_sheet_exports', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            // One current PDF per sheet; registering again replaces it.
            $table->foreignId('scope_sheet_id')->unique()->constrained('scope_sheets')->cascadeOnDelete();
            $table->string('full_pdf_path');
            $table->unsignedInteger('revision');
            $table->foreignId('generated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['scope_sheet_exports', 'scope_sheet_zone_photos', 'scope_sheet_zones', 'scope_sheet_presentations', 'scope_sheets'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
