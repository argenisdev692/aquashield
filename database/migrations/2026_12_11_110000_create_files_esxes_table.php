<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('files_esxes', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('file_name');
            $table->string('file_path');
            $table->unsignedBigInteger('file_size');
            // The owner. Users are soft deleted; a manual purge must not drop their estimates.
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['deleted_at', 'created_at']);
            $table->index(['deleted_at', 'file_name']);
            // Every read of an adjuster's own files starts here.
            $table->index(['uploaded_by', 'deleted_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('files_esxes');
    }
};
