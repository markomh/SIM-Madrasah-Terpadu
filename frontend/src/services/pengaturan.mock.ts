import type { PengaturanKedisiplinan, PengaturanService } from "./pengaturan.service";
import { mutateStore, loadStore, simulateLatency } from "./store";

export const pengaturanMock: PengaturanService = {
  async get(): Promise<PengaturanKedisiplinan> {
    await simulateLatency();
    return { ...loadStore().pengaturan };
  },
  async update(data: PengaturanKedisiplinan): Promise<PengaturanKedisiplinan> {
    await simulateLatency();
    mutateStore((store) => {
      store.pengaturan = { ...data };
    });
    return { ...data };
  },
};
