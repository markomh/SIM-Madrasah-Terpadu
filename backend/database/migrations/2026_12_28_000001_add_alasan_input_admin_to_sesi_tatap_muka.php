<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sesi_tatap_muka', function (Blueprint $table) {
            // Terisi = sesi diinput oleh Admin atas nama Guru Pelaksana (SRS Bab 10 poin 30).
            $table->text('alasan_input_admin')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sesi_tatap_muka', function (Blueprint $table) {
            $table->dropColumn('alasan_input_admin');
        });
    }
};
