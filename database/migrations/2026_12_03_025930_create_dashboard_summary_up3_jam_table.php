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
        Schema::create('dashboard_summary_up3_jam', function (Blueprint $table) {
            $table->id();

            /*
            |--------------------------------------------------------------------------
            | WAKTU
            |--------------------------------------------------------------------------
            */

            $table->date('tanggal');
            $table->time('jam');

            /*
            |--------------------------------------------------------------------------
            | UP3
            |--------------------------------------------------------------------------
            */

            $table->foreignId('up3_id')
                ->constrained('unit_pelayanan')
                ->cascadeOnDelete();

            /*
            |--------------------------------------------------------------------------
            | NILAI AGREGASI
            |--------------------------------------------------------------------------
            */

            $table->decimal('total_arus', 15, 2)
                ->default(0);

            $table->decimal('total_beban', 15, 6)
                ->default(0);

            /*
            |--------------------------------------------------------------------------
            | TIMESTAMP
            |--------------------------------------------------------------------------
            */

            $table->timestamps();

            /*
            |--------------------------------------------------------------------------
            | INDEX
            |--------------------------------------------------------------------------
            */

            $table->unique([
                'tanggal',
                'jam',
                'up3_id',
            ]);

            $table->index([
                'tanggal',
                'jam',
            ]);

            $table->index('up3_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dashboard_summary_up3_jam');
    }
};