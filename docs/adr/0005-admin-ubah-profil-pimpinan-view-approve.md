---
status: accepted
---
# Admin Madrasah mengubah profil, pimpinan hanya view dan approve di `/persetujuan`

Perubahan `profil_madrasah` hanya boleh dilakukan oleh **Admin Madrasah**. **Kepala Madrasah** (pimpinan) bersifat *view-only* atas profil madrasah, sementara aksi persetujuan tetap terpusat di `/persetujuan`. Pemisahan ini ditetapkan agar pola *maker/checker* konsisten saat diperluas secara bertahap menjadi lintas domain.

## Consequences

- `ProfilMadrasahPolicy::update` dan `EnforceApiContract` untuk `profil-madrasah` sama-sama membatasi mutasi ke `isAdminMadrasah`.
- Perluasan pembatasan serupa ke `/pengaturan` (ambang kedisiplinan) **ditunda sementara**; `PUT /pengaturan` tetap dapat diubah oleh Admin Madrasah dan Kepala Madrasah sesuai isu 08.
