<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gardu_induk_ulp', function (Blueprint $table) {
            $table->id();

            $table->foreignId('gardu_induk_id')
                ->constrained('gardu_induk')
                ->cascadeOnDelete();

            $table->foreignId('ulp_id')
                ->constrained('ulp')
                ->cascadeOnDelete();

            $table->unique([
                'gardu_induk_id',
                'ulp_id',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gardu_induk_ulp');
    }
};