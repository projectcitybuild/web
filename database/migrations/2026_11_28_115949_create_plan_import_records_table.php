<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_import_records', function (Blueprint $table) {
            $table->id();
            $table->string('source_table', 64);
            $table->string('source_id', 64);
            $table->timestamps();

            $table->unique(['source_table', 'source_id']);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('plan_import_records') && DB::table('plan_import_records')->exists()) {
            throw new RuntimeException('Refusing to drop Plan import markers while imported records exist.');
        }

        Schema::dropIfExists('plan_import_records');
    }
};
