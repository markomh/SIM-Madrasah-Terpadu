import type { SesiTatapMuka, AbsensiSiswa, StatusKehadiranGuru } from "@/types";
import type { SesiTatapMukaService, RekapKehadiranDetail } from "./sesi-tatap-muka.service";
import { mutateStore, loadStore, createId, maybeThrowSimulatedError, simulateLatency, nowIso } from "./store";
import { isKepalaMadrasah } from "@/lib/access";

const dayNames = ["Minggu", "Senin", "Selasa", "Rabu", "Kamis", "Jumat", "Sabtu"];

type Store = ReturnType<typeof loadStore>;

const pad = (n: number) => String(n).padStart(2, "0");
const isoLokal = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const isLibur = (store: Store, tanggal: string) => store.hariLibur.some((h) => h.tanggal === tanggal);

/** Jadwal berlaku sepanjang semesternya (SRS Bab 10 poin 16). */
function berlakuPada(store: Store, jadwal: Store["jadwal"][number], tanggal: string) {
  const rombel = store.rombel.find((r) => r.id_rombel === jadwal.id_rombel);
  const tahun = store.tahunAjaran.find((t) => t.id_tahun === rombel?.id_tahun);
  if (!tahun) return false;
  const awal = parseInt(tahun.nama_tahun, 10);
  return jadwal.semester === "Ganjil"
    ? tanggal >= `${awal}-07-01` && tanggal <= `${awal}-12-31`
    : tanggal >= `${awal + 1}-01-01` && tanggal <= `${awal + 1}-06-30`;
}

/** Sama dengan sesiTerjadwal di backend: slot sampai waktu berjalan, tanpa hari libur. */
function sesiTerjadwal(store: Store, jadwalGuru: Store["jadwal"], bulan: string) {
  const [year, month] = bulan.split("-").map(Number);
  const sekarang = new Date();
  const slot: { tanggal: string; sesi?: SesiTatapMuka }[] = [];

  for (const jadwal of jadwalGuru) {
    for (let d = new Date(year, month - 1, 1); d.getMonth() === month - 1; d.setDate(d.getDate() + 1)) {
      const tanggal = isoLokal(d);
      if (isLibur(store, tanggal)) continue;

      const sesi = store.sesiTatapMuka.find(
        (s) => s.id_jadwal === jadwal.id_jadwal && s.tanggal === tanggal && s.waktu_input
      );
      const terjadwal =
        dayNames[d.getDay()] === jadwal.hari &&
        berlakuPada(store, jadwal, tanggal) &&
        new Date(`${tanggal}T${jadwal.jam_selesai}`) <= sekarang;

      if (terjadwal || sesi) slot.push({ tanggal, sesi });
    }
  }
  return slot;
}

export const sesiTatapMukaMock: SesiTatapMukaService = {
  async getByRombelTanggal(id_rombel, tanggal) {
    maybeThrowSimulatedError();
    await simulateLatency();
    const store = loadStore();
    
    const dateObj = new Date(tanggal);
    const dayName = dayNames[dateObj.getDay()];
    
    // Cari jadwal untuk rombel ini di hari tersebut
    const jadwalHariIni = store.jadwal.filter(j => j.id_rombel === id_rombel && j.hari === dayName);
    
    // Pastikan semua sesi untuk jadwal hari ini sudah ter-inisialisasi
    const sesiList: SesiTatapMuka[] = [];
    
    let isMutated = false;
    mutateStore((mutStore) => {
      for (const jadwal of jadwalHariIni) {
        let sesi = mutStore.sesiTatapMuka.find(s => s.id_jadwal === jadwal.id_jadwal && s.tanggal === tanggal);
        if (!sesi) {
          sesi = {
            id_sesi: createId("st"),
            id_jadwal: jadwal.id_jadwal,
            tanggal,
            id_pegawai_pelaksana: null,
            waktu_input: null,
            is_guru_pengganti: false,
            id_izin_terkait: null,
            status_kehadiran_guru: "Tidak Terlaksana",
            jurnal_materi: null,
          };
          mutStore.sesiTatapMuka.push(sesi);
          isMutated = true;
        }
        sesiList.push(sesi);
      }
    });

    if (!isMutated) {
      return sesiList;
    }
    
    return loadStore().sesiTatapMuka.filter(s => 
      s.tanggal === tanggal && jadwalHariIni.some(j => j.id_jadwal === s.id_jadwal)
    );
  },

  async catatPresensi(id_sesi, id_pegawai_pelaksana, absensiSiswa, jurnal_materi, inputAdmin) {
    maybeThrowSimulatedError();
    await simulateLatency();
    
    let updatedSesi: SesiTatapMuka | null = null;
    mutateStore((store) => {
      const sesi = store.sesiTatapMuka.find(s => s.id_sesi === id_sesi);
      if (!sesi) throw new Error("Sesi tidak ditemukan");
      
      const jadwal = store.jadwal.find(j => j.id_jadwal === sesi.id_jadwal);
      if (!jadwal) throw new Error("Jadwal tidak ditemukan");

      // SRS Bab 10 poin 28: input pertama mengunci catatan kehadiran guru.
      if (sesi.waktu_input) {
        // Hanya Guru Pelaksana yang boleh mengisi jurnalnya (SRS Bab 9K).
        if (jurnal_materi !== null && sesi.id_pegawai_pelaksana === (inputAdmin?.id_penginput ?? id_pegawai_pelaksana)) {
          sesi.jurnal_materi = jurnal_materi;
        }
      } else {
        // SRS Bab 10 poin 30: input atas nama guru wajib beralasan dan ditandai.
        const atasNama = !!inputAdmin && inputAdmin.id_penginput !== id_pegawai_pelaksana;
        const alasan = inputAdmin?.alasan?.trim();
        if (atasNama && !alasan) throw new Error("Alasan wajib diisi bila menginput atas nama guru.");

        sesi.alasan_input_admin = atasNama ? alasan : null;
        sesi.id_pegawai_pelaksana = id_pegawai_pelaksana;
        sesi.waktu_input = nowIso();
        sesi.jurnal_materi = jurnal_materi;
      
        const isGuruPengganti = id_pegawai_pelaksana !== jadwal.id_pegawai;
        sesi.is_guru_pengganti = isGuruPengganti;
      
        if (!isGuruPengganti) {
          // Cek keterlambatan
          const [jam, menit] = jadwal.jam_mulai.split(":").map(Number);
          const waktuSeharusnya = new Date(sesi.tanggal);
          waktuSeharusnya.setHours(jam, menit, 0, 0);
        
          const waktuInput = new Date(sesi.waktu_input);
          const selisihMenit = (waktuInput.getTime() - waktuSeharusnya.getTime()) / 60000;
        
          if (selisihMenit > store.pengaturan.ambangToleransiTerlambatMenit) {
            sesi.status_kehadiran_guru = "Terlambat";
          } else {
            sesi.status_kehadiran_guru = "Tepat Waktu";
          }
          sesi.id_izin_terkait = null;
        } else {
          // Cek izin guru
          const izin = store.izinGuru.find(i => i.id_pegawai === jadwal.id_pegawai && i.tanggal_izin === sesi.tanggal);
          if (izin) {
            sesi.id_izin_terkait = izin.id_izin;
            sesi.status_kehadiran_guru = "Digantikan Terjadwal";
          } else {
            sesi.id_izin_terkait = null;
            sesi.status_kehadiran_guru = "Digantikan Mendadak";
          }
        }
      }

      // Simpan absensi siswa
      for (const abs of absensiSiswa) {
        // Hapus absensi sebelumnya jika ada
        const existingIdx = store.absensi.findIndex(a => a.id_siswa === abs.id_siswa && a.id_sesi === sesi.id_sesi);
        if (existingIdx >= 0) {
          store.absensi.splice(existingIdx, 1);
        }
        
        store.absensi.push({
          id_absensi: createId("ab"),
          tanggal: sesi.tanggal,
          id_siswa: abs.id_siswa,
          id_rombel: abs.id_rombel,
          id_sesi: sesi.id_sesi,
          status: abs.status,
          catatan: abs.catatan ?? null,
        });
      }
      
      store.auditLog.push({
        id_log: createId("au"),
        id_user: id_pegawai_pelaksana,
        nama_tabel: "sesi_tatap_muka",
        id_record: sesi.id_sesi,
        aksi: "Update",
        timestamp: nowIso(),
      });
      
      updatedSesi = sesi;
    });

    return updatedSesi!;
  },

  async getRekapTanggal(tanggal) {
    maybeThrowSimulatedError();
    await simulateLatency();
    const store = loadStore();
    
    const dateObj = new Date(tanggal);
    const dayName = dayNames[dateObj.getDay()];
    
    // Cari semua jadwal di hari ini
    const jadwalHariIni = isLibur(store, tanggal)
      ? []
      : store.jadwal.filter(j => j.hari === dayName && berlakuPada(store, j, tanggal));
    
    const result = {
      terjadwal: jadwalHariIni.length,
      diinput: 0,
      tepatWaktu: 0,
      terlambat: 0,
      digantikan: 0,
      daftarDetail: [] as RekapKehadiranDetail[],
    };
    
    for (const jadwal of jadwalHariIni) {
      const sesi = store.sesiTatapMuka.find(s => s.id_jadwal === jadwal.id_jadwal && s.tanggal === tanggal);
      
      const guruSeharusnya = store.pegawai.find(p => p.id_pegawai === jadwal.id_pegawai);
      const rombel = store.rombel.find(r => r.id_rombel === jadwal.id_rombel);
      const mapel = store.mapel.find(m => m.id_mapel === jadwal.id_mapel);
      
      let namaGuruPelaksana: string | null = null;
      let status = "Tidak Terlaksana";
      
      if (sesi && sesi.waktu_input) {
        result.diinput++;
        if (sesi.status_kehadiran_guru === "Tepat Waktu") result.tepatWaktu++;
        if (sesi.status_kehadiran_guru === "Terlambat") result.terlambat++;
        if (sesi.is_guru_pengganti) result.digantikan++;
        
        const guruPelaksana = store.pegawai.find(p => p.id_pegawai === sesi.id_pegawai_pelaksana);
        namaGuruPelaksana = guruPelaksana?.nama_lengkap_gelar ?? null;
        status = sesi.status_kehadiran_guru;
      }
      
      result.daftarDetail.push({
        id_sesi: sesi ? sesi.id_sesi : `unsaved_${jadwal.id_jadwal}`,
        nama_guru_seharusnya: guruSeharusnya?.nama_lengkap_gelar ?? "Unknown",
        nama_guru_pelaksana: namaGuruPelaksana,
        status,
        mapel: mapel?.nama_mapel ?? "Unknown",
        rombel: rombel?.nama_rombel ?? "Unknown",
        diinput_admin: !!sesi?.alasan_input_admin,
      });
    }
    
    return result;
  },

  async getRekapKedisiplinan(bulan) {
    maybeThrowSimulatedError();
    await simulateLatency();
    const store = loadStore();

    return store.pegawai.flatMap(guru => {
      // Guru BK tanpa jadwal mengajar tidak dievaluasi (SRS Bab 10 poin 15).
      const jadwalGuru = store.jadwal.filter(j => j.id_pegawai === guru.id_pegawai);
      if (jadwalGuru.length === 0) return [];

      // Pengecualian Kepala Madrasah berlaku pada rentang penugasannya.
      const masaKamad = store.penugasanJabatan.filter(
        p => p.id_pegawai === guru.id_pegawai && p.jenis_jabatan === "Kepala Madrasah"
      );
      const slot = sesiTerjadwal(store, jadwalGuru, bulan);
      const ditagih = slot.filter(s => !masaKamad.some(p =>
        p.tanggal_mulai <= s.tanggal &&
        (p.tanggal_selesai ? p.tanggal_selesai >= s.tanggal : p.status === "Aktif")
      ));
      if (ditagih.length === 0 && (slot.length > 0 || isKepalaMadrasah(guru.id_pegawai, store.penugasanJabatan))) {
        return [];
      }

      const hitung = (status: StatusKehadiranGuru) =>
        ditagih.filter(s => s.sesi?.status_kehadiran_guru === status).length;
      const tepatWaktu = hitung("Tepat Waktu");
      const terlambat = hitung("Terlambat");
      const digantikanMendadakBulanIni = hitung("Digantikan Mendadak");
      const totalSesi = ditagih.length;
      const realisasiJtmPersen = totalSesi > 0
        ? Math.round(((tepatWaktu + terlambat) / totalSesi) * 1000) / 10
        : 100;

      return [{
        id_pegawai: guru.id_pegawai,
        nama: guru.nama_lengkap_gelar,
        tepatWaktu,
        terlambat,
        digantikanTerjadwal: hitung("Digantikan Terjadwal"),
        digantikanMendadakBulanIni,
        totalSesi,
        realisasiJtmPersen,
        isFlagged:
          (totalSesi > 0 && realisasiJtmPersen < 80) ||
          digantikanMendadakBulanIni >= store.pengaturan.ambangFlagDigantikanMendadak,
      }];
    });
  }
};
