<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Витринный флаг «показывать турнирную таблицу».
 * null = авто (хардкод плей-офф-кубков в StandingsVisibility); true/false — будущее переопределение из админки.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->boolean('show_standings')->nullable()->after('ingest_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->dropColumn('show_standings');
        });
    }
};
