<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Legacy "processing" rows without a worker start were either enqueued (dispatched_at set) or were
     * never confirmed as enqueued (dispatched_at null). The latter are returned to pending, which is safe
     * because a new dispatch rotates the attempt token and makes any older queued copy a no-op.
     */
    public function up(): void
    {
        DB::table('item_content_moderation_outbox')
            ->where('status', 'processing')
            ->whereNull('processing_started_at')
            ->whereNotNull('dispatched_at')
            ->update(['status' => 'dispatched', 'updated_at' => now()]);

        DB::table('item_content_moderation_outbox')
            ->where('status', 'processing')
            ->whereNull('processing_started_at')
            ->whereNull('dispatched_at')
            ->update([
                'status' => 'pending',
                'attempt_token' => null,
                'next_attempt_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        DB::table('item_content_moderation_outbox')
            ->whereIn('status', ['dispatching', 'dispatched'])
            ->update(['status' => 'processing', 'updated_at' => now()]);
    }
};
