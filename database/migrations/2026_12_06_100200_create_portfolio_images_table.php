<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portfolio_images', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('portfolio_id')->constrained()->cascadeOnUpdate()->cascadeOnDelete();
            // The object key on the storage disk, never a URL.
            $table->string('path', 500);
            // Not unique: a reorder rewrites several rows, and the action keeps the run gapless.
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['portfolio_id', 'position'], 'portfolio_images_order_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portfolio_images');
    }
};
