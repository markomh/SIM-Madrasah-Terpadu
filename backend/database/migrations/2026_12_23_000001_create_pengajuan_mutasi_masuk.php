<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0002 — Pengajuan Mutasi Masuk disimpan terpisah dari Siswa.
 *
 * @see doc/backend.md Bab 4.3
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('riwayat_mutasi', function (Blueprint $table) {
            $table->foreignUuid('id_madrasah')->nullable()->constrained('madrasah', 'id_madrasah');
        });

        DB::statement('UPDATE riwayat_mutasi SET id_madrasah = (SELECT id_madrasah FROM siswa WHERE siswa.id_siswa = riwayat_mutasi.id_siswa)');

        Schema::table('riwayat_mutasi', function (Blueprint $table) {
            $table->uuid('id_madrasah')->nullable(false)->change();
            $table->uuid('id_siswa')->nullable()->change();
        });

        Schema::create('pengajuan_mutasi_masuk', function (Blueprint $table) {
            $table->uuid('id_pengajuan')->primary();
            $table->foreignUuid('id_madrasah')->constrained('madrasah', 'id_madrasah');
            $table->foreignUuid('id_mutasi')->unique()->constrained('riwayat_mutasi', 'id_mutasi')->cascadeOnDelete();
            $table->text('nik')->nullable();
            $table->string('nik_hash', 64)->nullable()->index();
            $table->string('nisn')->nullable();
            $table->string('nama_lengkap');
            $table->string('tempat_lahir');
            $table->date('tanggal_lahir');
            $table->enum('jenis_kelamin', ['L', 'P']);
            $table->string('agama');
            $table->string('nama_ibu_kandung');
            $table->foreignUuid('id_rombel_tujuan')->constrained('rombel', 'id_rombel');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengajuan_mutasi_masuk');
        // id_siswa sengaja dibiarkan nullable: baris mutasi masuk tanpa siswa akan menggagalkan rollback.
        Schema::table('riwayat_mutasi', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_madrasah');
        });
    }
};
