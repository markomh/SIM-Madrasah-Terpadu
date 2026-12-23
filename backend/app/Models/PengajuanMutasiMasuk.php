<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Ramsey\Uuid\Uuid;

/** Data calon siswa sebelum mutasi masuk disetujui (SRS Bab 9R). */
class PengajuanMutasiMasuk extends Model
{
    use BelongsToTenant;

    protected $table = 'pengajuan_mutasi_masuk';
    protected $primaryKey = 'id_pengajuan';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id_madrasah', 'id_mutasi', 'nik', 'nik_hash', 'nisn', 'nama_lengkap', 'tempat_lahir',
        'tanggal_lahir', 'jenis_kelamin', 'agama', 'nama_ibu_kandung', 'id_rombel_tujuan',
    ];

    protected $hidden = ['nik', 'nik_hash'];

    protected $casts = [
        'nik' => \App\Casts\EncryptedNik::class,
        'tanggal_lahir' => 'date',
    ];

    protected static function boot(): void
    {
        parent::boot();
        static::creating(fn ($m) => $m->id_pengajuan = $m->id_pengajuan ?: (string) Uuid::uuid4());
    }
}
