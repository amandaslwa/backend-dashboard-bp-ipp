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
Schema::create('dashboard_summary_jam', function (Blueprint $table) {
    $table->id();

    $table->date('tanggal');
    $table->time('jam');

    $table->foreignId('penyulang_id')
        ->constrained('penyulang')
        ->cascadeOnDelete();

    $table->foreignId('trafo_id')
        ->nullable()
        ->constrained('trafo')
        ->nullOnDelete();

    $table->foreignId('ulp_id')
        ->nullable()
        ->constrained('ulp')
        ->nullOnDelete();

    $table->foreignId('up3_id')
        ->nullable()
        ->constrained('unit_pelayanan')
        ->nullOnDelete();

    $table->decimal('total_arus', 15, 2)->default(0);
    $table->decimal('total_beban', 15, 6)->default(0);

    $table->timestamps();

    $table->unique([
        'tanggal',
        'jam',
        'penyulang_id'
    ]);

    $table->index([
        'tanggal',
        'jam'
    ]);

    $table->index('up3_id');
    $table->index('ulp_id');
    $table->index('trafo_id');
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dashboard_summary_jam');
    }
};
