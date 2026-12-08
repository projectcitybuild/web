<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_content_moderation_outbox', function (Blueprint $table) {
            $table->dateTime('dispatched_at', 6)->nullable()->after('attempt_count');
        });

        DB::table('item_content_moderation_outbox')
            ->where('status', 'processing')
            ->whereNotNull('processing_started_at')
            ->update(['dispatched_at' => DB::raw('processing_started_at')]);

        DB::table('item_content_moderation_outbox')
            ->where('status', 'processing')
            ->update(['processing_started_at' => null]);
    }

    public function down(): void
    {
        DB::table('item_content_moderation_outbox')
            ->where('status', 'processing')
            ->whereNull('processing_started_at')
            ->whereNotNull('dispatched_at')
            ->update(['processing_started_at' => DB::raw('dispatched_at')]);

        Schema::table('item_content_moderation_outbox', function (Blueprint $table) {
            $table->dropColumn('dispatched_at');
        });
    }
};
