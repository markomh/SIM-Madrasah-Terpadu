"use client";

import { useEffect, useState, type FormEvent } from "react";
import Link from "next/link";
import { ArrowLeft, Save } from "lucide-react";
import { AppShell } from "@/components/app-shell";
import { useAuth } from "@/components/auth-context";
import { useDataVersion } from "@/components/app-providers";
import { useToast } from "@/components/toast-context";
import {
  ErrorBlock,
  LoadingBlock,
  PageHeader,
  SurfaceCard,
} from "@/components/ui/primitives";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { isAdminMadrasah, isKepalaMadrasah } from "@/lib/access";
import { services } from "@/services";
import type { PengaturanKedisiplinan } from "@/services/pengaturan.service";

const DEFAULT_PENGATURAN: PengaturanKedisiplinan = {
  ambang_toleransi_terlambat_menit: 15,
  ambang_flag_digantikan_mendadak: 3,
  ambang_realisasi_jtm_persen: 80,
};

type FormErrors = Partial<Record<keyof PengaturanKedisiplinan, string>>;

function validate(form: PengaturanKedisiplinan): FormErrors {
  const errors: FormErrors = {};

  if (
    !Number.isInteger(form.ambang_toleransi_terlambat_menit) ||
    form.ambang_toleransi_terlambat_menit < 0 ||
    form.ambang_toleransi_terlambat_menit > 120
  ) {
    errors.ambang_toleransi_terlambat_menit = "Masukkan bilangan bulat antara 0 sampai 120 menit.";
  }

  if (
    !Number.isInteger(form.ambang_flag_digantikan_mendadak) ||
    form.ambang_flag_digantikan_mendadak < 1 ||
    form.ambang_flag_digantikan_mendadak > 30
  ) {
    errors.ambang_flag_digantikan_mendadak = "Masukkan bilangan bulat antara 1 sampai 30 kali/bulan.";
  }

  if (
    !Number.isInteger(form.ambang_realisasi_jtm_persen) ||
    form.ambang_realisasi_jtm_persen < 0 ||
    form.ambang_realisasi_jtm_persen > 100
  ) {
    errors.ambang_realisasi_jtm_persen = "Masukkan bilangan bulat antara 0 sampai 100%.";
  }

  return errors;
}

export default function PengaturanKedisiplinanPage() {
  const { currentUser, penugasanList } = useAuth();
  const { bump } = useDataVersion();
  const { toast } = useToast();

  const [form, setForm] = useState<PengaturanKedisiplinan>(DEFAULT_PENGATURAN);
  const [errors, setErrors] = useState<FormErrors>({});
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [loadError, setLoadError] = useState<string | null>(null);

  const canManage =
    !!currentUser &&
    (isAdminMadrasah(currentUser.id_pegawai, penugasanList) ||
      isKepalaMadrasah(currentUser.id_pegawai, penugasanList));

  useEffect(() => {
    if (!canManage) return;

    let active = true;
    services.pengaturan
      .get()
      .then((data) => {
        if (!active) return;
        setForm({
          ambang_toleransi_terlambat_menit: data.ambang_toleransi_terlambat_menit,
          ambang_flag_digantikan_mendadak: data.ambang_flag_digantikan_mendadak,
          ambang_realisasi_jtm_persen: data.ambang_realisasi_jtm_persen,
        });
        setLoadError(null);
      })
      .catch((err: unknown) => {
        if (!active) return;
        setLoadError(err instanceof Error ? err.message : "Gagal memuat pengaturan kedisiplinan.");
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => {
      active = false;
    };
  }, [canManage]);

  if (!canManage) {
    return (
      <AppShell title="Pengaturan Kedisiplinan">
        <ErrorBlock message="Halaman ini khusus untuk Admin Madrasah dan Kepala Madrasah." />
      </AppShell>
    );
  }

  const updateField = (key: keyof PengaturanKedisiplinan, raw: string) => {
    const parsed = raw === "" ? Number.NaN : Number(raw);
    setForm((prev) => ({ ...prev, [key]: parsed }));
    if (errors[key]) {
      setErrors((prev) => ({ ...prev, [key]: undefined }));
    }
  };

  const handleSubmit = async (e: FormEvent) => {
    e.preventDefault();
    const nextErrors = validate(form);
    if (Object.keys(nextErrors).length > 0) {
      setErrors(nextErrors);
      return;
    }

    setSaving(true);
    try {
      const saved = await services.pengaturan.update(form);
      setForm(saved);
      setErrors({});
      bump();
      toast("Ambang kedisiplinan berhasil disimpan.", "success");
    } catch (err: unknown) {
      toast(
        "Gagal menyimpan pengaturan: " + (err instanceof Error ? err.message : String(err)),
        "error"
      );
    } finally {
      setSaving(false);
    }
  };

  return (
    <AppShell title="Pengaturan Kedisiplinan">
      <PageHeader
        title="Pengaturan Ambang Kedisiplinan"
        description="Atur batas toleransi keterlambatan, realisasi JTM, dan flag penggantian mendadak untuk madrasah ini."
        action={
          <Link href="/kepegawaian/kedisiplinan">
            <Button variant="secondary" iconLeft={<ArrowLeft className="h-4 w-4" />}>
              Kembali ke Rekap
            </Button>
          </Link>
        }
      />

      <div className="max-w-2xl">
        {loading ? (
          <LoadingBlock label="Memuat pengaturan ambang..." />
        ) : loadError ? (
          <ErrorBlock message={loadError} />
        ) : (
          <SurfaceCard title="Parameter Evaluasi Kehadiran & JTM">
            <form onSubmit={handleSubmit} className="space-y-5">
              <Input
                id="ambang-toleransi-terlambat"
                label="Toleransi Keterlambatan (menit)"
                type="number"
                min={0}
                max={120}
                step={1}
                tabular
                value={Number.isNaN(form.ambang_toleransi_terlambat_menit) ? "" : form.ambang_toleransi_terlambat_menit}
                onChange={(e) => updateField("ambang_toleransi_terlambat_menit", e.target.value)}
                error={errors.ambang_toleransi_terlambat_menit}
                helperText="Bawaan: 15 menit. Berlaku untuk pencatatan presensi sesi berikutnya."
              />

              <Input
                id="ambang-realisasi-jtm"
                label="Ambang Minimum Realisasi JTM (%)"
                type="number"
                min={0}
                max={100}
                step={1}
                tabular
                value={Number.isNaN(form.ambang_realisasi_jtm_persen) ? "" : form.ambang_realisasi_jtm_persen}
                onChange={(e) => updateField("ambang_realisasi_jtm_persen", e.target.value)}
                error={errors.ambang_realisasi_jtm_persen}
                helperText="Bawaan: 80%. Guru diberi flag bila realisasi JTM bulanan di bawah ambang ini."
              />

              <Input
                id="ambang-flag-mendadak"
                label="Ambang Flag Digantikan Mendadak (kali/bulan)"
                type="number"
                min={1}
                max={30}
                step={1}
                tabular
                value={Number.isNaN(form.ambang_flag_digantikan_mendadak) ? "" : form.ambang_flag_digantikan_mendadak}
                onChange={(e) => updateField("ambang_flag_digantikan_mendadak", e.target.value)}
                error={errors.ambang_flag_digantikan_mendadak}
                helperText="Bawaan: 3 kali. Guru diberi flag bila sesi Digantikan Mendadak mencapai atau melebihi batas ini."
              />

              <div className="border-t border-border pt-4 flex items-center justify-between gap-3">
                <p className="text-xs text-muted">
                  Perubahan ambang rekap langsung berlaku saat halaman Kedisiplinan dibuka ulang. Catatan kehadiran sesi yang sudah tersimpan tidak dihitung ulang.
                </p>
                <Button
                  type="submit"
                  variant="primary"
                  loading={saving}
                  iconLeft={<Save className="h-4 w-4" />}
                >
                  Simpan Pengaturan
                </Button>
              </div>
            </form>
          </SurfaceCard>
        )}
      </div>
    </AppShell>
  );
}
