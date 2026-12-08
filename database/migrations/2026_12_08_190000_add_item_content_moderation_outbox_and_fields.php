<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_content_versions', function (Blueprint $table): void {
            $table->json('content_fields')->nullable()->after('content');
            $table->json('moderation_results')->nullable()->after('findings');
        });

        Schema::table('item_content_audits', function (Blueprint $table): void {
            $table->string('moderation_status', 16)->default('pending')->after('metadata');
            $table->index(['moderation_status', 'created_at']);
        });

        Schema::create('item_content_moderation_outbox', function (Blueprint $table): void {
            $table->uuid('audit_id')->primary();
            $table->foreign('audit_id')
                ->references('id')
                ->on('item_content_audits')
                ->cascadeOnDelete();
            $table->string('status', 16)->default('pending');
            $table->unsignedInteger('attempt_count')->default(0);
            $table->dateTime('next_attempt_at', 6);
            $table->dateTime('processing_started_at', 6)->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps(6);

            $table->index(['status', 'next_attempt_at']);
            $table->index(['status', 'updated_at']);
        });

        DB::table('item_content_audits as audits')
            ->join('item_content_versions as versions', 'versions.id', '=', 'audits.content_version_id')
            ->select(['audits.id', 'versions.scan_status'])
            ->orderBy('audits.id')
            ->chunkById(500, function ($audits): void {
                foreach ($audits as $audit) {
                    DB::table('item_content_audits')
                        ->where('id', $audit->id)
                        ->update(['moderation_status' => $audit->scan_status]);

                    if (in_array($audit->scan_status, ['pending', 'failed'], true)) {
                        DB::table('item_content_moderation_outbox')->insert([
                            'audit_id' => $audit->id,
                            'status' => 'pending',
                            'attempt_count' => 0,
                            'next_attempt_at' => now(),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }, 'audits.id', 'id');
    }

    public function down(): void
    {
        Schema::dropIfExists('item_content_moderation_outbox');

        Schema::table('item_content_audits', function (Blueprint $table): void {
            $table->dropIndex(['moderation_status', 'created_at']);
            $table->dropColumn('moderation_status');
        });

        Schema::table('item_content_versions', function (Blueprint $table): void {
            $table->dropColumn(['content_fields', 'moderation_results']);
        });
    }
};
