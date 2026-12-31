<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profil_madrasah', function (Blueprint $table) {
            // Ambang realisasi JTM bulanan (%) untuk evaluasi kedisiplinan guru (SRS Bab 10 poin 15).
            $table->integer('ambang_realisasi_jtm_persen')->default(80);
        });
    }

    public function down(): void
    {
        Schema::table('profil_madrasah', function (Blueprint $table) {
            $table->dropColumn('ambang_realisasi_jtm_persen');
        });
    }
};
