import type { PenugasanJabatan } from "@/types";
import { loadStore, mutateStore } from "./store";
import { simulateLatency } from "./store";

export async function getAllPenugasan(): Promise<PenugasanJabatan[]> {
  await simulateLatency();
  return loadStore().penugasanJabatan;
}

export async function getPenugasanByPegawai(idPegawai: string): Promise<PenugasanJabatan[]> {
  await simulateLatency();
  return loadStore().penugasanJabatan.filter((p) => p.id_pegawai === idPegawai);
}

export async function createPenugasan(data: Omit<PenugasanJabatan, "id_penugasan" | "status" | "tanggal_selesai">): Promise<PenugasanJabatan> {
  await simulateLatency();
  return mutateStore((store) => {
    const id = `pj_${Math.random().toString(36).slice(2, 8)}`;
    const newItem: PenugasanJabatan = {
      ...data,
      id_penugasan: id,
      status: "Aktif",
      tanggal_selesai: null,
    };
    store.penugasanJabatan.push(newItem);
    return newItem;
  }) as unknown as PenugasanJabatan;
}

export async function akhiriPenugasan(idPenugasan: string, tanggalSelesai: string): Promise<void> {
  await simulateLatency();
  mutateStore((store) => {
    const item = store.penugasanJabatan.find((p) => p.id_penugasan === idPenugasan);
    if (item) {
      item.status = "Berakhir";
      item.tanggal_selesai = tanggalSelesai;

      // ADR 0004: surat yang menunggu tanda tangan mantan Kepala Madrasah kembali ke Draf.
      const masihKamad = store.penugasanJabatan.some(
        (p) => p.id_pegawai === item.id_pegawai && p.jenis_jabatan === "Kepala Madrasah" && p.status === "Aktif",
      );
      if (!masihKamad) {
        store.surat = store.surat.map((s) =>
          s.id_penandatangan === item.id_pegawai && s.status === "Menunggu TTD"
            ? { ...s, status: "Draf", id_penandatangan: undefined }
            : s,
        );
      }
    }
  });
}

export const mockPenugasanJabatanService = {
  getAll: getAllPenugasan,
  getByPegawai: getPenugasanByPegawai,
  create: createPenugasan,
  akhiri: akhiriPenugasan,
};
