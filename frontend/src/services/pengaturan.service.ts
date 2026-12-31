export type PengaturanKedisiplinan = {
  ambang_toleransi_terlambat_menit: number;
  ambang_flag_digantikan_mendadak: number;
  ambang_realisasi_jtm_persen: number;
};

export interface PengaturanService {
  get(): Promise<PengaturanKedisiplinan>;
  update(data: PengaturanKedisiplinan): Promise<PengaturanKedisiplinan>;
}
