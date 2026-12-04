<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_summary_gi_jam', function (Blueprint $table) {
            $table->id();

            $table->date('tanggal');
            $table->time('jam');

            $table->foreignId('gardu_induk_id')
                ->constrained('gardu_induk')
                ->cascadeOnDelete();

            $table->decimal('total_arus', 15, 2)
                ->default(0);

            $table->decimal('total_beban', 15, 6)
                ->default(0);

            $table->timestamps();

            $table->unique([
                'tanggal',
                'jam',
                'gardu_induk_id'
            ]);

            $table->index([
                'gardu_induk_id',
                'tanggal',
                'jam'
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_summary_gi_jam');
    }
};