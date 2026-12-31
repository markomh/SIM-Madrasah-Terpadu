<?php

namespace App\Policies;

use App\Models\Pegawai;
use App\Models\ProfilMadrasah;
use App\Services\PegawaiAccessService;

/**
 * ProfilMadrasahPolicy
 *
 * Kebijakan otorisasi terpusat untuk profil madrasah.
 * Hak akses sesuai docs/adr/0005-admin-ubah-profil-pimpinan-view-approve.md:
 * - Admin Madrasah: Update profil madrasah
 * - Kepala Madrasah: View-only (approval terpusat di /persetujuan)
 */
class ProfilMadrasahPolicy
{
    public function __construct(private PegawaiAccessService $accessService) {}

    /**
     * Apakah pegawai boleh memperbarui profil madrasah?
     */
    public function update(Pegawai $user): bool
    {
        return $this->accessService->isAdminMadrasah($user);
    }
}
