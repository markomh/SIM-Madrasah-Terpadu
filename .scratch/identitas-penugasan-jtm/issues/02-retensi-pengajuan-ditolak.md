# 02: Retensi 60 hari pengajuan yang ditolak

**What to build:** Data pribadi anak pada Pengajuan Mutasi Masuk yang ditolak hilang sendiri setelah 60 hari (SRS Bab 10 poin 31).

**Blocked by:** None (can start immediately)

**Status:** ready-for-agent

- [ ] Perintah terjadwal harian menghapus baris pengajuan dan berkas pendukung setelah 60 hari sejak ditolak
- [ ] Alasan, sekolah asal, nomor surat, dan salinan data pribadi di log audit dikosongkan oleh proses sistem
- [ ] Tanggal, keputusan, dan penyetuju tetap ada
- [ ] Pengajuan yang belum 60 hari, menunggu, atau disetujui tidak tersentuh
- [ ] Aman dijalankan berulang; diuji dengan waktu yang dimajukan
- [ ] Bila data tersimpan di tempat yang tidak bisa dikosongkan tanpa mengubah skema atau aturan audit, berhenti dan laporkan
