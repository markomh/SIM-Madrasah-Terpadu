"use client";

import { useMemo } from "react";
import { ChevronLeft, ChevronRight } from "lucide-react";
import {
    SurfaceCard,
    Button,
    Select,
} from "@/components/ui/primitives";
import type { JadwalPelajaran, Rombel, MataPelajaran } from "@/types";

interface FilterPanelProps {
    jadwal: JadwalPelajaran[];
    rombelMap: Record<string, Rombel>;
    mapelMap: Record<string, MataPelajaran>;
    selectedJadwalKey: string;
    onSelectJadwal: (key: string) => void;

    currentPage: number;
    pageSize: number;
    totalSiswa: number;
    onPrevPage: () => void;
    onNextPage: () => void;

    selectedSemester: number;
    classAvg: number | null;
    maxScore: number | null;
    minScore: number | null;
    tuntasCount: number;
    totalBobot: number;
}

export function FilterPanel({
    jadwal,
    rombelMap,
    mapelMap,
    selectedJadwalKey,
    onSelectJadwal,
    currentPage,
    pageSize,
    totalSiswa,
    onPrevPage,
    onNextPage,
    selectedSemester,
    classAvg,
    maxScore,
    minScore,
    tuntasCount,
    totalBobot,
}: FilterPanelProps) {
    // Group jadwal by unique rombel+mapel+semester combination
    const jadwalOptions = useMemo(() => {
        const seen = new Set<string>();
        return jadwal.filter((j) => {
            const key = `${j.id_rombel}_${j.id_mapel}_${j.semester}`;
            if (seen.has(key)) return false;
            seen.add(key);
            return true;
        });
    }, [jadwal]);

    const selectedJadwal = useMemo(() => {
        return jadwal.find((j) => `${j.id_rombel}_${j.id_mapel}_${j.semester}` === selectedJadwalKey) ?? null;
    }, [jadwal, selectedJadwalKey]);

    const currentRombel = selectedJadwal ? rombelMap[selectedJadwal.id_rombel] : null;
    const currentMapel = selectedJadwal ? mapelMap[selectedJadwal.id_mapel] : null;

    const totalPages = Math.ceil(totalSiswa / pageSize);
    const startIdx = (currentPage - 1) * pageSize + 1;
    const endIdx = Math.min(currentPage * pageSize, totalSiswa);

    return (
        <div className="space-y-4">
            {/* Jadwal Selection */}
            <SurfaceCard className="p-4 shadow-xs">
                <h3 className="text-xs font-bold uppercase tracking-wider text-muted mb-3">
                    Pilih Jadwal Mengajar
                </h3>
                <Select
                    value={selectedJadwalKey}
                    onChange={(e) => onSelectJadwal(e.target.value)}
                    className="w-full text-xs"
                >
                    <option value="">-- Pilih Jadwal --</option>
                    {jadwalOptions.map((j) => {
                        const romb = rombelMap[j.id_rombel];
                        const mapel = mapelMap[j.id_mapel];
                        return (
                            <option
                                key={`${j.id_rombel}_${j.id_mapel}_${j.semester}`}
                                value={`${j.id_rombel}_${j.id_mapel}_${j.semester}`}
                            >
                                {romb?.nama_rombel ?? "?"} • {mapel?.nama_mapel ?? "?"} • Sem {j.semester}
                            </option>
                        );
                    })}
                </Select>
            </SurfaceCard>

            {/* Context Display (Read-Only) */}
            {selectedJadwal && (
                <SurfaceCard className="p-4 shadow-xs">
                    <h3 className="text-xs font-bold uppercase tracking-wider text-muted mb-3">
                        Konteks Penilaian
                    </h3>
                    <div className="space-y-2 text-xs">
                        <div className="flex justify-between">
                            <span className="text-muted">Rombel:</span>
                            <span className="font-semibold text-ink">
                                {currentRombel?.nama_rombel ?? "?"}
                            </span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-muted">Mata Pelajaran:</span>
                            <span className="font-semibold text-ink">
                                {currentMapel?.nama_mapel ?? "?"}
                            </span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-muted">Semester:</span>
                            <span className="font-semibold text-ink">{selectedSemester}</span>
                        </div>
                        <div className="flex justify-between pt-2 border-t border-border">
                            <span className="text-muted">Total Siswa Aktif:</span>
                            <span className="font-bold text-primary">{totalSiswa}</span>
                        </div>
                    </div>
                </SurfaceCard>
            )}

            {/* Summary Metrics */}
            <div className="grid grid-cols-2 gap-2">
                <SurfaceCard className="p-3 shadow-xs">
                    <p className="text-[10px] font-semibold uppercase tracking-wider text-muted truncate">
                        Rata-rata Kelas
                    </p>
                    <p className="mt-1.5 text-xl font-extrabold text-primary">
                        {classAvg !== null ? classAvg.toFixed(1) : "—"}
                    </p>
                </SurfaceCard>

                <SurfaceCard className="p-3 shadow-xs">
                    <p className="text-[10px] font-semibold uppercase tracking-wider text-muted truncate">
                        Nilai Max/Min
                    </p>
                    <p className="mt-1.5 text-sm font-bold text-ink">
                        {maxScore ?? "—"} <span className="text-xs font-normal text-muted">/ {minScore ?? "—"}</span>
                    </p>
                </SurfaceCard>

                <SurfaceCard className="p-3 shadow-xs">
                    <p className="text-[10px] font-semibold uppercase tracking-wider text-muted truncate">
                        Tuntas ≥75
                    </p>
                    <p className="mt-1.5 text-lg font-bold text-success">
                        {tuntasCount}/{totalSiswa}
                    </p>
                </SurfaceCard>

                <SurfaceCard className="p-3 shadow-xs">
                    <p className="text-[10px] font-semibold uppercase tracking-wider text-muted truncate">
                        Total Bobot
                    </p>
                    <p className="mt-1.5 text-lg font-bold text-ink">{totalBobot}%</p>
                </SurfaceCard>
            </div>

            {/* Pagination Controls */}
            {totalPages > 1 && (
                <SurfaceCard className="p-3 shadow-xs">
                    <div className="flex items-center justify-between gap-2">
                        <Button
                            variant="secondary"
                            size="sm"
                            iconLeft={<ChevronLeft className="h-3.5 w-3.5" />}
                            onClick={onPrevPage}
                            disabled={currentPage === 1}
                            className="text-xs"
                        >
                            Sebelumnya
                        </Button>

                        <span className="text-xs font-medium text-muted">
                            Siswa {startIdx}–{endIdx} dari {totalSiswa}
                            <br />
                            Halaman {currentPage} / {totalPages}
                        </span>

                        <Button
                            variant="secondary"
                            size="sm"
                            iconLeft={<ChevronRight className="h-3.5 w-3.5" />}
                            onClick={onNextPage}
                            disabled={currentPage === totalPages}
                            className="text-xs"
                        >
                            Selanjutnya
                        </Button>
                    </div>
                </SurfaceCard>
            )}
        </div>
    );
}
