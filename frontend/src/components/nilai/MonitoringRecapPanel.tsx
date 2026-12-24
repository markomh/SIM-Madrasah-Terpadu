"use client";

import { useEffect, useState, useMemo } from "react";
import { useTahunAjaran, useDataVersion } from "@/components/app-providers";
import { useAuth } from "@/components/auth-context";
import { services } from "@/services";
import { isAdminMadrasah, isKepalaMadrasah } from "@/lib/access";
import {
    SurfaceCard,
    LoadingBlock,
    Select,
} from "@/components/ui/primitives";
import type { Pegawai, Rombel, MataPelajaran, Siswa } from "@/types";
import type { NilaiSiswa, KomponenNilai } from "@/types/nilai";

interface MonitoringRecapPanelProps {
    currentUser: Pegawai;
    canViewAllRombel?: boolean;
}

interface RecapRow {
    siswa: Siswa;
    scores: Record<string, number | null>; // id_mapel -> nilai rata-rata per subject
}

export function MonitoringRecapPanel({
    currentUser,
    canViewAllRombel = false,
}: MonitoringRecapPanelProps) {
    const { selectedSemester } = useTahunAjaran();
    const { version } = useDataVersion();
    const { penugasanList } = useAuth();

    const [rombels, setRombels] = useState<Rombel[]>([]);
    const [selectedRombelId, setSelectedRombelId] = useState<string>("");
    const [mapels, setMapels] = useState<MataPelajaran[]>([]);
    const [komponen, setKomponen] = useState<KomponenNilai[]>([]);
    const [siswaList, setSiswaList] = useState<Siswa[]>([]);
    const [nilaiList, setNilaiList] = useState<NilaiSiswa[]>([]);
    const [loading, setLoading] = useState(true);

    // Load rombels (filter berdasarkan role)
    useEffect(() => {
        services.referensi.getRombel().then((allRombel) => {
            const isKamadOrAdmin =
                isAdminMadrasah(currentUser.id_pegawai, penugasanList) ||
                isKepalaMadrasah(currentUser.id_pegawai, penugasanList);

            let availableRombel = allRombel;

            if (!isKamadOrAdmin) {
                // Wali kelas: hanya rombel yang menjadi binaan
                availableRombel = allRombel.filter((r) => r.id_wali_kelas === currentUser.id_pegawai);
            }

            setRombels(availableRombel);

            // Auto-select pertama rombel user (or first available)
            const myRombel = availableRombel.find((r) => r.id_wali_kelas === currentUser.id_pegawai);
            const initialId = myRombel ? myRombel.id_rombel : availableRombel[0]?.id_rombel || "";
            setSelectedRombelId(initialId);
        });

        services.referensi.getMapel().then((allMapel) => {
            // Limit ke 8 subject terbanyak digunakan
            setMapels(allMapel.slice(0, 8));
        });
    }, [currentUser, penugasanList]);

    // Load siswa + nilai + komponen saat rombel berubah
    useEffect(() => {
        if (!selectedRombelId) {
            setSiswaList([]);
            setNilaiList([]);
            setKomponen([]);
            return;
        }

        setLoading(true);

        Promise.all([
            services.keanggotaan.getAnggotaAktif({ id_rombel: selectedRombelId }),
            services.siswa.getAll(),
            services.nilai.getNilai({
                id_rombel: selectedRombelId,
                semester: selectedSemester,
            }),
            // Load all komponen to get mapel mapping
            services.nilai.getKomponen(""), // Empty filter to get all komponen
        ])
            .then(([anggota, allSiswa, allNilai, allKomponen]) => {
                const activeIds = new Set(anggota.map((a) => a.id_siswa));
                const filteredSiswa = allSiswa.filter((s) => activeIds.has(s.id_siswa));
                setSiswaList(filteredSiswa);
                setNilaiList(allNilai);
                setKomponen(allKomponen);
            })
            .finally(() => setLoading(false));
    }, [selectedRombelId, selectedSemester, version]);

    // Build recap rows: per siswa, aggregate nilai by subject (mapel)
    const recapRows: RecapRow[] = useMemo(() => {
        // Map komponen by id for fast lookup
        const komponenMap = Object.fromEntries(komponen.map(k => [k.id_komponen, k]));

        return siswaList.map((siswa) => {
            const scores: Record<string, number | null> = {};

            mapels.forEach((mapel) => {
                // Find all nilai for this siswa + components that belong to this mapel
                const mapelNilai = nilaiList.filter((n) => {
                    if (n.id_siswa !== siswa.id_siswa) return false;
                    const kompObj = komponenMap[n.id_komponen];
                    return kompObj && kompObj.id_mapel === mapel.id_mapel;
                });

                if (mapelNilai.length === 0) {
                    scores[mapel.id_mapel] = null;
                } else {
                    // Hitung rata-rata nilai (simple average of all components)
                    const avg =
                        mapelNilai.reduce((sum, n) => sum + (n.nilai ?? 0), 0) / mapelNilai.length;
                    scores[mapel.id_mapel] = Math.round(avg);
                }
            });

            return { siswa, scores };
        });
    }, [siswaList, nilaiList, mapels, komponen]);

    const selectedRombel = rombels.find((r) => r.id_rombel === selectedRombelId);

    const getStatusColor = (score: number | null): string => {
        if (score === null) return "text-muted"; // No data
        if (score >= 75) return "text-success font-bold"; // Tuntas
        return "text-amber font-semibold"; // Belum tuntas
    };

    return (
        <SurfaceCard className="p-4 shadow-sm">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-3 mb-4">
                <div className="flex items-center gap-3">
                    <label className="text-xs font-bold uppercase tracking-wider text-muted">
                        📊 Monitoring Rombel
                    </label>
                    {rombels.length > 0 && (
                        <Select
                            value={selectedRombelId}
                            onChange={(e) => setSelectedRombelId(e.target.value)}
                            className="text-xs font-semibold w-48"
                        >
                            {rombels.map((r) => (
                                <option key={r.id_rombel} value={r.id_rombel}>
                                    {r.nama_rombel}
                                    {r.id_wali_kelas === currentUser.id_pegawai ? " (Binaan)" : ""}
                                </option>
                            ))}
                        </Select>
                    )}
                </div>

                <span className="text-xs text-muted">
                    <strong className="text-ink">{selectedSemester}</strong> •{" "}
                    <strong className="text-ink">{siswaList.length}</strong> siswa aktif
                </span>
            </div>

            {loading ? (
                <LoadingBlock label="Memuat data monitoring..." />
            ) : recapRows.length === 0 ? (
                <div className="p-6 text-center text-muted text-sm">
                    Tidak ada siswa aktif di rombel ini atau data belum tersedia.
                </div>
            ) : (
                <div className="overflow-x-auto max-h-80 overflow-y-auto">
                    <table className="w-full border-collapse text-left text-xs">
                        <thead className="sticky top-0 z-10">
                            <tr className="border-b border-border bg-paper text-muted font-bold uppercase tracking-wider">
                                <th className="p-3 text-center w-12">No</th>
                                <th className="p-3 min-w-40">Nama Siswa</th>
                                {mapels.map((m) => (
                                    <th
                                        key={m.id_mapel}
                                        className="p-3 text-center min-w-24 border-l border-border/50 bg-paper/60"
                                        title={m.nama_mapel}
                                    >
                                        {m.kode_mapel}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {recapRows.map((row, idx) => (
                                <tr key={row.siswa.id_siswa} className="hover:bg-paper/30 transition-colors">
                                    <td className="p-3 text-center text-muted font-medium">
                                        {idx + 1}
                                    </td>
                                    <td className="p-3 font-semibold text-ink">
                                        {row.siswa.nama_lengkap}
                                    </td>

                                    {mapels.map((mapel) => {
                                        const score = row.scores[mapel.id_mapel];
                                        return (
                                            <td
                                                key={`${row.siswa.id_siswa}-${mapel.id_mapel}`}
                                                className={`p-3 text-center border-l border-border/50 ${getStatusColor(
                                                    score
                                                )}`}
                                            >
                                                {score !== null ? score : "—"}
                                            </td>
                                        );
                                    })}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            {/* Legend */}
            <div className="mt-3 pt-3 border-t border-border/50 flex flex-wrap gap-4 text-xs">
                <div className="flex items-center gap-1.5">
                    <span className="h-2.5 w-2.5 rounded-full bg-success" />
                    <span className="text-muted">≥75 (Tuntas)</span>
                </div>
                <div className="flex items-center gap-1.5">
                    <span className="h-2.5 w-2.5 rounded-full bg-amber" />
                    <span className="text-muted">&lt;75 (Belum)</span>
                </div>
                <div className="flex items-center gap-1.5">
                    <span className="h-2.5 w-2.5 rounded-full bg-muted" />
                    <span className="text-muted">— (Belum Input)</span>
                </div>
            </div>
        </SurfaceCard>
    );
}
