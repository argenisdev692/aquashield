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
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->longText('brief')->nullable()->after('topic');
            $table->string('brief_hash', 64)->nullable()->after('brief');
            $table->string('service')->nullable()->after('brief_hash');
            $table->string('offer')->nullable()->after('service');
            $table->text('additional_instructions')->nullable()->after('offer');
            $table->string('aspect_ratio', 8)->default('9:16')->after('additional_instructions');
            $table->unsignedSmallInteger('target_duration')->default(30)->after('aspect_ratio');
            $table->string('voice_id', 100)->nullable()->after('target_duration');

            $table->unsignedInteger('approved_storyboard_version')->nullable()->after('approved_script_version');
            $table->string('approved_snapshot_hash', 64)->nullable()->after('approved_storyboard_version');
            $table->timestamp('video_approved_at')->nullable()->after('approved_by');
            $table->foreignId('video_approved_by')->nullable()->after('video_approved_at')
                ->constrained('users')->onUpdate('cascade')->onDelete('set null');
            $table->string('video_approval_hash', 64)->nullable()->after('video_approved_by');
            $table->unsignedInteger('estimated_cost_minor')->default(0)->after('video_approval_hash');
            $table->unsignedInteger('spent_cost_minor')->default(0)->after('estimated_cost_minor');

            $table->index(['created_by', 'status', 'created_at'], 'campaigns_owner_status_created_index');
            $table->index(['status', 'scheduled_at'], 'campaigns_status_scheduled_index');
        });

        // Map the pre-Studio lifecycle onto the explicit state machine.
        DB::table('campaigns')->where('status', 'generating')->update(['status' => 'script_generating']);
        DB::table('campaigns')->where('status', 'ready')->update(['status' => 'script_review']);
        DB::table('campaigns')->where('status', 'needs_review')->update(['status' => 'script_review']);

        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement(
                "CREATE UNIQUE INDEX campaigns_in_flight_unique ON campaigns (created_by, brief_hash) WHERE status = 'script_generating' AND deleted_at IS NULL"
            );
        } else {
            Schema::table('campaigns', function (Blueprint $table): void {
                $table->index(['created_by', 'brief_hash'], 'campaigns_in_flight_lookup_index');
            });
        }
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS campaigns_in_flight_unique');
        } else {
            Schema::table('campaigns', function (Blueprint $table): void {
                $table->dropIndex('campaigns_in_flight_lookup_index');
            });
        }

        Schema::table('campaigns', function (Blueprint $table): void {
            $table->dropIndex('campaigns_owner_status_created_index');
            $table->dropIndex('campaigns_status_scheduled_index');
            $table->dropConstrainedForeignId('video_approved_by');
            $table->dropColumn([
                'brief', 'brief_hash', 'service', 'offer', 'additional_instructions', 'aspect_ratio',
                'target_duration', 'voice_id', 'approved_storyboard_version', 'approved_snapshot_hash',
                'video_approved_at', 'video_approval_hash', 'estimated_cost_minor', 'spent_cost_minor',
            ]);
        });
    }
};
