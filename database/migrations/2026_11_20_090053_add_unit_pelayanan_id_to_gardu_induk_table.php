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
            $table->foreignId('unit_pelayanan_id')
                ->nullable()
                ->after('id')
                ->constrained('unit_pelayanan')
                ->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('gardu_induk', function (Blueprint $table) {
            $table->dropForeign(['unit_pelayanan_id']);
            $table->dropColumn('unit_pelayanan_id');
        });
    }
};
