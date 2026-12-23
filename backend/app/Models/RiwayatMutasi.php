<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Ramsey\Uuid\Uuid;

class RiwayatMutasi extends Model
{
    use BelongsToTenant;

    protected $table = 'riwayat_mutasi';
    protected $primaryKey = 'id_mutasi';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id_madrasah',
        'id_siswa',
        'jenis_mutasi',
        'sekolah_asal',
        'sekolah_tujuan',
        'tanggal_mutasi',
        'no_surat_mutasi',
        'alasan',
        'id_tahun_ajaran',
        'status_persetujuan',
        'diajukan_oleh',
        'disetujui_oleh',
        'tanggal_persetujuan',
        'id_surat_skp',
    ];


    // Relasi pengajuan tidak diserialisasi mentah; API memakai atribut `calon`.
    protected $hidden = ['pengajuan'];

    protected $appends = ['calon'];

    protected $casts = [
        'tanggal_mutasi'      => 'date',
        'tanggal_persetujuan' => 'datetime',
    ];

    protected static function boot(): void
    {
        parent::boot();
        static::creating(function ($m) {
            $m->id_mutasi = $m->id_mutasi ?: (string) Uuid::uuid4();
            // Di luar request (seeder, job) tidak ada konteks tenant.
            $m->id_madrasah = $m->id_madrasah ?: Siswa::find($m->id_siswa)?->id_madrasah;
        });
    }

    public function pengajuan()
    {
        return $this->hasOne(PengajuanMutasiMasuk::class, 'id_mutasi');
    }

    public function getCalonAttribute(): ?array
    {
        $calon = $this->relationLoaded('pengajuan') ? $this->pengajuan : null;

        return $calon?->only(['nama_lengkap', 'nisn', 'id_rombel_tujuan']);
    }

    public function siswa()
    {
        return $this->belongsTo(Siswa::class, 'id_siswa');
    }

    public function tahunAjaran()
    {
        return $this->belongsTo(TahunAjaran::class, 'id_tahun_ajaran');
    }

    public function diajukanOleh()
    {
        return $this->belongsTo(Pegawai::class, 'diajukan_oleh');
    }

    public function disetujuiOleh()
    {
        return $this->belongsTo(Pegawai::class, 'disetujui_oleh');
    }
}
