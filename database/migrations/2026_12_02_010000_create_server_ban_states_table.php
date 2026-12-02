<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('server_ban_states', function (Blueprint $table) {
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->uuid('banned_uuid');
            $table->bigInteger('state_version')->default(-1);
            $table->boolean('is_banned')->default(false);
            $table->char('payload_hash', 64)->nullable();
            $table->longText('response_body')->nullable();
            $table->timestamps();
            $table->primary(['server_id', 'banned_uuid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_ban_states');
    }
};
