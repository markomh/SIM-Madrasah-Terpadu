# SIM Madrasah Terpadu

Glosarium domain untuk sistem informasi manajemen madrasah multi-tenant. Hanya berisi arti istilah; aturan ada di SRS.

## Language

### Orang dan penugasan

**Orang**:
Individu dengan satu identitas (NIK) dan satu akun login, terlepas dari di berapa madrasah ia bertugas.
_Avoid_: User, akun pegawai

**Pegawai**:
Keanggotaan seorang Orang sebagai Guru atau Tendik di satu Madrasah, berjenis Induk atau Tambahan.
_Avoid_: Orang, karyawan

**Satminkal**:
Satuan pendidikan induk seorang Orang secara administrasi; bisa berada di luar aplikasi.
_Avoid_: Sekolah asal, madrasah utama

**Hubungan Kepegawaian**:
Status kepegawaian seorang Orang beserta Satminkalnya.
_Avoid_: Pegawai, penugasan

**Sertifikasi**:
Sertifikat pendidik milik seorang Orang untuk satu Bidang Sertifikasi.
_Avoid_: Mapel sertifikasi

**Bidang Sertifikasi**:
Kategori keahlian nasional yang menjadi dasar linearitas mata pelajaran.
_Avoid_: Mata pelajaran

**Siswa**:
Peserta didik yang sudah resmi terdaftar di satu Madrasah.
_Avoid_: Calon siswa, pendaftar

### Mutasi dan persetujuan

**Pengajuan Mutasi Masuk**:
Permohonan menerima anak dari sekolah lain yang belum disetujui; anak tersebut belum menjadi Siswa.
_Avoid_: Siswa pending, draf siswa

**Persetujuan Mandiri**:
Persetujuan yang diberikan oleh Orang yang sama dengan pengajunya.
_Avoid_: Auto-approve

### Beban mengajar

**Penugasan Mengajar**:
Tugas mengajar satu mata pelajaran di satu rombel menurut SK Pembagian Tugas.
_Avoid_: Jadwal

**JTM SK**:
Jam tatap muka per minggu menurut Penugasan Mengajar.

**JTM Terjadwal**:
Jam tatap muka per minggu yang sudah ditempatkan di jadwal.
_Avoid_: Realisasi JTM

### Kehadiran

**Sesi Tatap Muka**:
Satu pertemuan terjadwal antara guru dan rombel pada tanggal tertentu.
_Avoid_: Jam pelajaran, jadwal

**Guru Pelaksana**:
Pegawai yang pertama kali mencatat presensi pada suatu Sesi Tatap Muka.
_Avoid_: Guru terjadwal

**Koreksi Presensi**:
Perubahan status kehadiran siswa setelah presensi sesi pertama kali dicatat.
_Avoid_: Input ulang, absensi harian
