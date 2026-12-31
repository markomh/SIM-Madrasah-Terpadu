import type { PengaturanKedisiplinan, PengaturanService } from "./pengaturan.service";
import { apiClient } from "./api-client";

export const pengaturanApi: PengaturanService = {
  async get(): Promise<PengaturanKedisiplinan> {
    return apiClient.get<PengaturanKedisiplinan>("/pengaturan");
  },

  async update(data: PengaturanKedisiplinan): Promise<PengaturanKedisiplinan> {
    return apiClient.put<PengaturanKedisiplinan>("/pengaturan", data);
  },
};
