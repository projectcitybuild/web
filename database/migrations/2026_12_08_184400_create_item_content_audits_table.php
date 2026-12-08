<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_content_audits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('server_id')->constrained()->restrictOnDelete();
            $table->uuid('event_id');
            $table->dateTime('occurred_at', 6);
            $table->string('player_uuid', 36);
            $table->string('player_name', 64)->nullable();
            $table->string('content_type', 32);
            $table->longText('content');
            $table->json('metadata');
            $table->string('scan_status', 16)->default('pending');
            $table->json('findings')->nullable();
            $table->string('severity', 16)->nullable();
            $table->timestamps(6);

            $table->unique(['server_id', 'event_id']);
            $table->index(['player_uuid', 'occurred_at']);
            $table->index('scan_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_content_audits');
    }
};
