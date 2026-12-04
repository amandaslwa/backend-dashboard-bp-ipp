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
        Schema::create('pengukuran', function (Blueprint $table) {
            $table->id();

            $table->foreignId('penyulang_id')
                ->constrained('penyulang')
                ->cascadeOnDelete();

            $table->date('tanggal');
            $table->time('jam');

            $table->decimal('arus', 10, 2)->nullable();
            $table->decimal('tegangan', 10, 2)->nullable();
            $table->decimal('beban_mw', 10, 2)->nullable();

            $table->timestamps();

            $table->unique([
                'penyulang_id',
                'tanggal',
                'jam'
            ]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pengukuran');
    }
};
