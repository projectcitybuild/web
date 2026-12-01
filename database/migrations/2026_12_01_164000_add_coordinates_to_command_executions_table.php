<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('command_executions', function (Blueprint $table) {
            $table->string('world_uuid', 36)->nullable();
            $table->double('x')->nullable();
            $table->double('y')->nullable();
            $table->double('z')->nullable();
            $table->float('pitch')->nullable();
            $table->float('yaw')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('command_executions', function (Blueprint $table) {
            $table->dropColumn(['world_uuid', 'x', 'y', 'z', 'pitch', 'yaw']);
        });
    }
};
