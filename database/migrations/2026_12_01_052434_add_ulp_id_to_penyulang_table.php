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
        Schema::table('penyulang', function (Blueprint $table) {
            $table->foreignId('ulp_id')
                ->nullable()
                ->after('trafo_id')
                ->constrained('ulp')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('penyulang', function (Blueprint $table) {
            //
        });
    }
};
