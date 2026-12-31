import type { SesiTatapMuka, AbsensiSiswa } from "@/types";

export type RekapKehadiranDetail = {
  id_sesi: string;
  nama_guru_seharusnya: string;
  nama_guru_pelaksana: string | null;
  status: string;
  mapel: string;
  rombel: string;
  diinput_admin?: boolean;
};

export type RekapKedisiplinanGuru = {
  id_pegawai: string;
  nama: string;
  tepatWaktu: number;
  terlambat: number;
  digantikanTerjadwal: number;
  digantikanMendadakBulanIni: number;
  totalSesi: number;
  realisasiJtmPersen: number;
  isFlagged: boolean;
  flag_realisasi_rendah: boolean;
  flag_digantikan_mendadak: boolean;
};

/** Diisi hanya bila Admin Madrasah yang menginput (SRS Bab 10 poin 30). */
export type InputAdmin = { id_penginput: string; alasan: string | null };

export interface SesiTatapMukaService {
  getByRombelTanggal(id_rombel: string, tanggal: string): Promise<SesiTatapMuka[]>;
  catatPresensi(
    id_sesi: string,
    id_pegawai_pelaksana: string,
    absensiSiswa: Array<Omit<AbsensiSiswa, "id_absensi" | "tanggal" | "id_sesi">>,
    jurnal_materi: string | null,
    inputAdmin?: InputAdmin
  ): Promise<SesiTatapMuka>;
  getRekapTanggal(tanggal: string): Promise<{
    terjadwal: number;
    diinput: number;
    tepatWaktu: number;
    terlambat: number;
    digantikan: number;
    daftarDetail: RekapKehadiranDetail[];
  }>;
  getRekapKedisiplinan(bulan: string): Promise<RekapKedisiplinanGuru[]>;
}
