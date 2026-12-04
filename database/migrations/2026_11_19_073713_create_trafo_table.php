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
        Schema::create('trafo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gardu_induk_id')
                ->constrained('gardu_induk')
                ->cascadeOnDelete();

            $table->string('nama');
            $table->decimal('kapasitas', 10, 2)->nullable();
            $table->string('tegangan')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trafo');
    }
};
