<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_content_moderation_outbox', function (Blueprint $table) {
            $table->uuid('attempt_token')->nullable()->after('dispatched_at');
        });
    }

    public function down(): void
    {
        Schema::table('item_content_moderation_outbox', function (Blueprint $table) {
            $table->dropColumn('attempt_token');
        });
    }
};
