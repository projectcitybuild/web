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
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->uuid('event_id');
            $table->string('type', 100);
            $table->string('detector', 100);
            $table->string('severity', 16);
            $table->dateTime('occurred_at');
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
            $table->dateTime('first_seen_at');
            $table->dateTime('last_seen_at');
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('accounts')->nullOnDelete();
            $table->string('resolution_reason', 32)->nullable();
            $table->timestamps();

            $table->unique(['server_id', 'event_id']);
            $table->unique(['server_id', 'active_deduplication_key']);
            $table->index(['status', 'severity']);
            $table->index('severity');
            $table->index('type');
            $table->index(['server_id', 'deduplication_key', 'status']);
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
