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
        Schema::create('command_executions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('player_uuid', 36)->nullable();
            $table->foreignId('elevation_id')
                ->nullable()
                ->constrained('player_op_elevations');
            $table->string('actor_type', 32);
            $table->string('command_root');
            $table->text('command_input')->nullable();
            $table->boolean('was_op');
            $table->string('outcome', 32);
            $table->timestamp('created_at');

            $table->index(['elevation_id', 'created_at']);
            $table->index(['player_uuid', 'created_at']);
            $table->index(['command_root', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('command_executions');
    }
};
