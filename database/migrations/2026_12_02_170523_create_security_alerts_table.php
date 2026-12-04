<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('security_alerts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('event_id');
            $table->string('type', 100);
            $table->string('detector', 100);
            $table->string('severity', 16);
            $table->dateTime('occurred_at', 6);
            $table->string('player_uuid', 36)->nullable();
            $table->string('player_name', 64)->nullable();
            $table->string('title', 160);
            $table->text('description');
            $table->string('deduplication_key', 191);
            $table->string('active_deduplication_key', 191)->nullable();
            $table->json('evidence');
            $table->string('status', 16)->default('open');
            $table->foreignId('assigned_to')->nullable()->constrained('accounts')->nullOnDelete();
            $table->unsignedInteger('occurrence_count')->default(1);
            $table->dateTime('first_seen_at', 6);
            $table->dateTime('last_seen_at', 6);
            $table->dateTime('closed_at', 6)->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('accounts')->nullOnDelete();
            $table->string('resolution_reason', 32)->nullable();
            $table->timestamps(6);

            $table->unique('event_id');
            $table->unique('active_deduplication_key');
            $table->index(['status', 'severity']);
            $table->index('severity');
            $table->index('type');
            $table->index(['deduplication_key', 'status']);
            $table->index('player_uuid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('security_alerts');
    }
};
