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
            $table->foreignId('ulp_id')
                ->nullable()
                ->after('unit_pelayanan_id')
                ->constrained('ulp')
                ->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('gardu_induk', function (Blueprint $table) {
            $table->dropForeign(['ulp_id']);
            $table->dropColumn('ulp_id');
        });
    }
};
