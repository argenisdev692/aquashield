<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            // SQLite cannot add a CHECK constraint with ALTER TABLE. Keep the
            // canonical varchar(20) + CHECK definition in the CREATE statement.
            DB::statement(<<<'SQL'
                CREATE TABLE blog_categories (
                    id integer PRIMARY KEY AUTOINCREMENT NOT NULL,
                    uuid varchar NOT NULL,
                    blog_category_name varchar NOT NULL,
                    blog_category_slug varchar NOT NULL,
                    blog_category_description text,
                    blog_category_image varchar,
                    status varchar(20) NOT NULL DEFAULT 'active'
                        CHECK (status IN ('active', 'suspended')),
                    user_id integer,
                    created_at timestamp,
                    updated_at timestamp,
                    deleted_at timestamp,
                    CONSTRAINT blog_categories_uuid_unique UNIQUE (uuid),
                    CONSTRAINT blog_categories_blog_category_slug_unique UNIQUE (blog_category_slug),
                    CONSTRAINT blog_categories_user_id_foreign FOREIGN KEY (user_id)
                        REFERENCES users (id) ON DELETE SET NULL
                )
                SQL);
            DB::statement('CREATE INDEX blog_categories_status_created_at_index ON blog_categories (status, created_at)');

            return;
        }

        Schema::create('blog_categories', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('blog_category_name', 150);
            $table->string('blog_category_slug', 180)->unique();
            $table->text('blog_category_description')->nullable();
            $table->string('blog_category_image')->nullable();
            $table->string('status', 20)->default('active');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'created_at']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE blog_categories
            ADD CONSTRAINT blog_categories_status_check
            CHECK (status IN ('active', 'suspended'))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_categories');
    }
};
