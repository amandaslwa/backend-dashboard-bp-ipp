<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_summary_penyulang', function (Blueprint $table) {
            $table->id();

            $table->foreignId('penyulang_id')
                ->constrained('penyulang')
                ->cascadeOnDelete();

            $table->foreignId('trafo_id')
                ->nullable()
                ->constrained('trafo')
                ->nullOnDelete();

            $table->foreignId('up3_id')
                ->nullable()
                ->constrained('unit_pelayanan')
                ->nullOnDelete();

            $table->decimal('total_arus_siang', 15, 2)->default(0);
            $table->decimal('total_mw_siang', 15, 6)->default(0);

            $table->decimal('total_arus_malam', 15, 2)->default(0);
            $table->decimal('total_mw_malam', 15, 6)->default(0);

            $table->decimal('total_beban', 15, 6)->default(0);
            $table->decimal('puncak_beban', 15, 6)->default(0);
            $table->decimal('beban_terendah', 15, 6)->default(0);
            $table->decimal('rata_rata', 15, 6)->default(0);

            $table->timestamps();

            $table->unique('penyulang_id');
            $table->index('trafo_id');
            $table->index('up3_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_summary_penyulang');
    }
};