<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('server_event_receipts', function (Blueprint $table) {
            $table->longText('processing_payload')->nullable()->after('payload_hash');
            $table->index(['event_type', 'updated_at'], 'server_event_receipts_recovery_index');
        });
    }

    public function down(): void
    {
        Schema::table('server_event_receipts', function (Blueprint $table) {
            $table->dropIndex('server_event_receipts_recovery_index');
            $table->dropColumn('processing_payload');
        });
    }
};
