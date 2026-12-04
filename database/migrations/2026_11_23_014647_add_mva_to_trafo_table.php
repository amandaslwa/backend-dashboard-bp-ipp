<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trafo', function (Blueprint $table) {
            $table->decimal('mva', 10, 2)
                ->nullable()
                ->after('nama');
        });
    }

    public function down(): void
    {
        Schema::table('trafo', function (Blueprint $table) {
            $table->dropColumn('mva');
        });
    }
};