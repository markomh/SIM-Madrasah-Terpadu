---
status: accepted
---
# Orang dipisahkan dari Pegawai

Guru dapat bertugas di lebih dari satu madrasah, sedangkan `pegawai` terikat ke satu tenant dan memegang email login yang unik. Identitas dan login dipindah ke **Orang**; **Pegawai** menjadi penugasan per madrasah, sehingga data operasional tetap terisolasi per tenant. Alternatif yang ditolak: satu akun `pegawai` per madrasah, karena orang yang sama harus memakai email berbeda dan identitasnya terduplikasi.

## Consequences

Orang menjadi data lintas tenant. Identitas hanya diubah oleh Orang itu sendiri dengan persetujuan Kepala Madrasah, dan madrasah dipilih setelah login (SRS Bab 9Q, Bab 10 poin 25 dan 29). NIP, NPK, dan Sertifikasi melekat pada Orang. Status kepegawaian dan Satminkal dipisah sebagai Hubungan Kepegawaian, dan Penugasan Mengajar dipisah dari jadwal. Isolasi tenant tetap penuh: madrasah lain hanya melihat nama satuan pendidikan induk.
