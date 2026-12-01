<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('server_event_receipts', function (Blueprint $table) {
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('event_type', 100);
            $table->uuid('event_id');
            $table->char('payload_hash', 64);
            $table->longText('response_body')->nullable();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->timestamps();
            $table->unique(['server_id', 'event_type', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_event_receipts');
    }
};
