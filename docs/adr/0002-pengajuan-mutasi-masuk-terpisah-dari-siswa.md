---
status: accepted
---
# Pengajuan Mutasi Masuk disimpan terpisah dari Siswa

Data anak yang menunggu persetujuan disimpan sebagai **Pengajuan Mutasi Masuk**; baris `siswa` baru dibuat saat disetujui. Alternatif yang ditolak: membuat `siswa` sejak pengajuan dengan status khusus, karena anak yang ditolak tetap tercatat sebagai siswa dan setiap query harus ingat menyaringnya.

## Consequences

`riwayat_mutasi.id_siswa` kosong untuk mutasi masuk yang belum disetujui. Data pribadi pengajuan yang ditolak dihapus setelah 60 hari (SRS Bab 9R, Bab 10 poin 10 dan 31).
