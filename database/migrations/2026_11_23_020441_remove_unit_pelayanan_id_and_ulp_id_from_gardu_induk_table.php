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
        Schema::table('gardu_induk', function (Blueprint $table) {
            $table->dropForeign(['unit_pelayanan_id']);
            $table->dropForeign(['ulp_id']);

            $table->dropColumn([
                'unit_pelayanan_id',
                'ulp_id',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('gardu_induk', function (Blueprint $table) {
            $table->foreignId('unit_pelayanan_id')
                ->nullable()
                ->constrained('unit_pelayanan')
                ->cascadeOnDelete();

            $table->foreignId('ulp_id')
                ->nullable()
                ->constrained('ulp')
                ->cascadeOnDelete();
        });
    }
};
