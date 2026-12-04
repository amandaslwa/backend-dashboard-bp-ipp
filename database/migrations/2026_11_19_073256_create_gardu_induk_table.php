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
        Schema::create('gardu_induk', function (Blueprint $table) {
            $table->id();

            $table->foreignId('unit_pelayanan_id')
                ->constrained('unit_pelayanan')
                ->cascadeOnDelete();

            $table->string('nama');
            $table->string('kode')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('gardu_induk');
    }
};
