import type { StatusPersetujuan } from "./keanggotaan";

export type JenisMutasi = "Masuk" | "Keluar";

export type BerkasPendukung = {
  id_berkas: string;
  nama_file: string;
  ukuran_kb: number;
  tipe_file: string;
  data_url?: string;
  diunggah_pada: string;
};

export type RiwayatMutasi = {
  id_mutasi: string;
  /** null: mutasi masuk yang belum disetujui (ADR 0002) */
  id_siswa: string | null;
  jenis_mutasi: JenisMutasi;
  sekolah_asal: string | null;
  sekolah_tujuan: string | null;
  tanggal_mutasi: string;
  no_surat_mutasi: string | null;
  alasan: string | null; // null: data pengajuan ditolak sudah dihapus (ADR 0002)
  status_persetujuan: Exclude<StatusPersetujuan, "Tidak Perlu">;
  diajukan_oleh: string;
  disetujui_oleh: string | null;
  tanggal_persetujuan: string | null;
  id_tahun: string;
  id_surat_skp?: string | null;
  berkas_pendukung?: BerkasPendukung[] | null;
  siswa?: {
    id_siswa: string;
    nama_lengkap: string;
    nisn: string;
  } | null;
  calon?: {
    nama_lengkap: string;
    nisn: string | null;
    id_rombel_tujuan: string;
  } | null;
};
