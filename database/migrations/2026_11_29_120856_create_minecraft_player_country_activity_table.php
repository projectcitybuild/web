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
        Schema::create('minecraft_player_country_activity', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_id')->constrained('players')->cascadeOnDelete();
            $table->char('country_code', 2);
            $table->date('activity_date');
            $table->unsignedInteger('connections')->default(1);
            $table->timestamps();

            $table->unique(['player_id', 'country_code', 'activity_date'], 'mpca_player_country_date_unique');
            $table->index(['activity_date', 'player_id'], 'mpca_activity_player_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('minecraft_player_country_activity');
    }
};
