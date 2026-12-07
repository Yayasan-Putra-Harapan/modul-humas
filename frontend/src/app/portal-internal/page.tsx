"use client";

import AppSidebar from "@/components/app-sidebar";
import { useEffect, useState, useCallback } from "react";
import { Send, ClipboardCheck, Inbox, CheckCircle2, Clock, CalendarDays, ListChecks, Plus, Trash2 } from "lucide-react";
import { formatTanggal, formatTanggalWaktu } from "@/lib/format-date";
import { useMdmUnits } from "@/lib/use-mdm-units";
import { getBidangHumasLabel } from "@/lib/bidang-humas";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

function getXsrfToken(): string {
  if (typeof document === "undefined") return "";
  const match = document.cookie.split("; ").find((r) => r.startsWith("XSRF-TOKEN="));
  return match ? decodeURIComponent(match.substring("XSRF-TOKEN=".length)) : "";
}

type LaporanSaya = {
  id: number;
  jenis_masukan: string;
  judul_masukan: string;
  isi_masukan: string;
  prioritas: string;
  status_masukan: string;
  arahan_pimpinan: string | null;
  created_at: string;
  tindak_lanjut?: Array<{ id: number; deskripsi_tindak_lanjut: string }>;
};

type ChecklistItem = {
  id: number;
  judul_tugas: string;
  tahap: string;
  is_selesai: boolean;
  batas_waktu: string | null;
};

type TugasPic = {
  id: number;
  nama_kegiatan: string;
  tujuan: string | null;
  deskripsi: string | null;
  lingkup: string;
  bidang_humas?: string | null;
  tahun_perencanaan: number | null;
  unit_pengaju_id: number | null;
  tanggal_mulai: string;
  tanggal_selesai: string | null;
  anggaran: string | null;
  lokasi_kegiatan?: string | null;
  jumlah_peserta?: number | null;
  tautan_dokumentasi?: string | null;
  catatan_dokumentasi?: string | null;
  penanggung_jawab_dokumentasi?: string | null;
  status: string;
  catatan_evaluasi: string | null;
  keputusan_evaluasi: string | null;
  rekomendasi_tahun_berikutnya: string | null;
  checklist_total?: number;
  checklist_selesai?: number;
  progres_persen?: number;
  checklist?: ChecklistItem[];
  pengaju?: { name: string } | null;
};

const keputusanLabel: Record<string, string> = {
  dilanjutkan_tahun_berikutnya: "Dilanjutkan Tahun Berikutnya",
  dilanjutkan_dengan_perbaikan: "Dilanjutkan dengan Perbaikan",
  tidak_dilanjutkan: "Tidak Dilanjutkan",
};

export default function PortalInternalPage() {
  const { getUnitName } = useMdmUnits();
  const [laporan, setLaporan] = useState<LaporanSaya[]>([]);
  const [tugasPic, setTugasPic] = useState<TugasPic[]>([]);
  const [loading, setLoading] = useState(true);
  const [feedback, setFeedback] = useState<string | null>(null);

  // Form Lapor Masukan Internal
  const [jenis, setJenis] = useState("Keluhan");
  const [judul, setJudul] = useState("");
  const [isi, setIsi] = useState("");
  const [prioritas, setPrioritas] = useState("normal");
  const [submitting, setSubmitting] = useState(false);

  // Modal Evaluasi PIC
  const [evalTarget, setEvalTarget] = useState<TugasPic | null>(null);
  const [evalCatatan, setEvalCatatan] = useState("");
  const [evalKeputusan, setEvalKeputusan] = useState("dilanjutkan_tahun_berikutnya");
  const [evalRekomendasi, setEvalRekomendasi] = useState("");
  const [evalPeserta, setEvalPeserta] = useState("");
  const [evalDokTautan, setEvalDokTautan] = useState("");
  const [evalDokCatatan, setEvalDokCatatan] = useState("");
  const [newChecklistMap, setNewChecklistMap] = useState<Record<number, { judul: string; tahap: string; batas: string }>>({});

  const loadData = useCallback(async () => {
    setLoading(true);
    const r = await fetch(`${API}/api/portal-internal/ringkasan`, {
      credentials: "include",
      headers: { Accept: "application/json" },
    });
    if (r.ok) {
      const json = await r.json();
      setLaporan(json.data?.laporan_saya ?? []);
      setTugasPic(json.data?.tugas_pic ?? []);
    }
    setLoading(false);
  }, []);

  useEffect(() => {
    loadData();
  }, [loadData]);

  const handleLapor = async (e: React.FormEvent) => {
    e.preventDefault();
    setSubmitting(true);
    try {
      const r = await fetch(`${API}/api/portal-internal/lapor`, {
        method: "POST",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
        body: JSON.stringify({
          jenis_masukan: jenis,
          judul_masukan: judul,
          isi_masukan: isi,
          prioritas,
        }),
      });
      const json = await r.json();
      if (r.ok) {
        setFeedback(json.message ?? "Laporan berhasil dikirim ke Humas Unit.");
        setJudul("");
        setIsi("");
        loadData();
      } else {
        setFeedback(json.message ?? "Gagal mengirim laporan.");
      }
    } finally {
      setSubmitting(false);
    }
  };

  const handleEvaluasiPic = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!evalTarget) return;
    const r = await fetch(`${API}/api/portal-internal/kegiatan/${evalTarget.id}/evaluasi`, {
      method: "PUT",
      credentials: "include",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "X-XSRF-TOKEN": getXsrfToken(),
      },
      body: JSON.stringify({
        catatan_evaluasi: evalCatatan,
        keputusan_evaluasi: evalKeputusan,
        rekomendasi_tahun_berikutnya: evalRekomendasi || null,
        jumlah_peserta: evalPeserta ? Number(evalPeserta) : null,
        tautan_dokumentasi: evalDokTautan || null,
        catatan_dokumentasi: evalDokCatatan || null,
      }),
    });
    const json = await r.json();
    if (r.ok) {
      setFeedback(json.message ?? "Laporan realisasi PIC tersimpan.");
      setEvalTarget(null);
      setEvalCatatan("");
      setEvalKeputusan("dilanjutkan_tahun_berikutnya");
      setEvalRekomendasi("");
      setEvalPeserta("");
      setEvalDokTautan("");
      setEvalDokCatatan("");
      loadData();
    } else {
      setFeedback(json.message ?? "Gagal menyimpan evaluasi.");
    }
  };

  const handleToggleChecklist = async (kegiatanId: number, checklistId: number) => {
    const r = await fetch(`${API}/api/perencanaan/${kegiatanId}/checklist/${checklistId}/toggle`, {
      method: "PUT",
      credentials: "include",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "X-XSRF-TOKEN": getXsrfToken(),
      },
    });
    if (r.ok) {
      loadData();
    } else {
      const json = await r.json().catch(() => null);
      setFeedback(json?.message ?? "Gagal memperbarui checklist.");
    }
  };

  const handleAddChecklistPic = async (kegiatanId: number) => {
    const draft = newChecklistMap[kegiatanId];
    const judulTugas = (draft?.judul ?? "").trim();
    if (!judulTugas) return;
    const r = await fetch(`${API}/api/perencanaan/${kegiatanId}/checklist`, {
      method: "POST",
      credentials: "include",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "X-XSRF-TOKEN": getXsrfToken(),
      },
      body: JSON.stringify({
        judul_tugas: judulTugas,
        tahap: draft?.tahap || "pelaksanaan",
        batas_waktu: draft?.batas || undefined,
      }),
    });
    if (r.ok) {
      setNewChecklistMap((prev) => ({ ...prev, [kegiatanId]: { judul: "", tahap: "pelaksanaan", batas: "" } }));
      loadData();
    } else {
      const json = await r.json().catch(() => null);
      setFeedback(json?.message ?? "Gagal menambah item checklist.");
    }
  };

  const handleDeleteChecklistPic = async (kegiatanId: number, checklistId: number) => {
    const r = await fetch(`${API}/api/perencanaan/${kegiatanId}/checklist/${checklistId}`, {
      method: "DELETE",
      credentials: "include",
      headers: {
        Accept: "application/json",
        "X-XSRF-TOKEN": getXsrfToken(),
      },
    });
    if (r.ok) {
      loadData();
    } else {
      const json = await r.json().catch(() => null);
      setFeedback(json?.message ?? "Gagal menghapus item checklist.");
    }
  };

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex">
      <AppSidebar />

      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-6">
          <h1 className="text-2xl font-bold text-[#0b1f4b]">Portal Guru, Wali Kelas & PIC Kegiatan</h1>
          <p className="mt-1 text-sm text-slate-500">
            Kirim laporan atau masukan langsung dari kelas ke Humas unit, pantau tindak lanjutnya, dan laporkan realisasi tugas PIC kegiatan.
          </p>
        </div>

        {feedback && (
          <div className="mb-6 flex items-center justify-between rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800">
            <span>{feedback}</span>
            <button onClick={() => setFeedback(null)} className="text-xs underline">
              Tutup
            </button>
          </div>
        )}

        <div className="grid gap-6 lg:grid-cols-3">
          {/* Form Lapor ke Humas */}
          <div className="rounded-xl border bg-white p-6 shadow-sm lg:col-span-1">
            <div className="mb-4 flex items-center gap-2">
              <Inbox className="h-5 w-5 text-blue-600" strokeWidth={1.75} />
              <h2 className="text-base font-semibold">Lapor / Kirim Masukan ke Humas</h2>
            </div>

            <form onSubmit={handleLapor} className="space-y-3 text-sm">
              <div>
                <label className="mb-1 block font-medium text-slate-700">Jenis Laporan</label>
                <select
                  value={jenis}
                  onChange={(e) => setJenis(e.target.value)}
                  className="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500"
                >
                  <option value="Keluhan">Keluhan / Kendala Kelas</option>
                  <option value="Permintaan Liputan">Permintaan Liputan / Publikasi</option>
                  <option value="Saran">Saran / Usulan</option>
                  <option value="Informasi">Informasi Wali Murid</option>
                </select>
              </div>

              <div>
                <label className="mb-1 block font-medium text-slate-700">Judul Laporan</label>
                <input
                  required
                  value={judul}
                  onChange={(e) => setJudul(e.target.value)}
                  placeholder="Contoh: Proyektor Kelas 8A Bermasalah"
                  className="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500"
                />
              </div>

              <div>
                <label className="mb-1 block font-medium text-slate-700">Prioritas</label>
                <select
                  value={prioritas}
                  onChange={(e) => setPrioritas(e.target.value)}
                  className="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500"
                >
                  <option value="rendah">Rendah</option>
                  <option value="normal">Normal</option>
                  <option value="tinggi">Tinggi</option>
                  <option value="mendesak">Mendesak</option>
                </select>
              </div>

              <div>
                <label className="mb-1 block font-medium text-slate-700">Detail Laporan</label>
                <textarea
                  required
                  rows={4}
                  value={isi}
                  onChange={(e) => setIsi(e.target.value)}
                  placeholder="Jelaskan kejadian atau kebutuhan dari kelas Anda..."
                  className="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500"
                />
              </div>

              <button
                type="submit"
                disabled={submitting}
                className="flex w-full items-center justify-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2.5 font-medium text-white hover:bg-blue-700 disabled:opacity-50"
              >
                <Send className="h-4 w-4" strokeWidth={1.75} />
                <span>{submitting ? "Mengirim..." : "Kirim ke Humas"}</span>
              </button>
            </form>
          </div>

          {/* Kanan: Riwayat Laporan Saya + Tugas PIC */}
          <div className="space-y-6 lg:col-span-2">
            {/* Tugas PIC Kegiatan */}
            <div className="rounded-xl border bg-white p-6 shadow-sm">
              <div className="mb-4 flex items-center gap-2">
                <ClipboardCheck className="h-5 w-5 text-emerald-600" strokeWidth={1.75} />
                <h2 className="text-base font-semibold">Tugas Kegiatan Sebagai PIC</h2>
              </div>

              {loading ? (
                <p className="text-sm text-slate-400">Memuat tugas PIC...</p>
              ) : tugasPic.length === 0 ? (
                <p className="text-sm text-slate-400">Anda belum ditunjuk sebagai PIC pada kegiatan mana pun.</p>
              ) : (
                <div className="space-y-4">
                  {tugasPic.map((k) => (
                    <div key={k.id} className="rounded-xl border border-slate-200 p-4 space-y-3">
                      <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                        <div>
                          <div className="flex flex-wrap items-center gap-2">
                            <p className="font-semibold text-slate-900">{k.nama_kegiatan}</p>
                            <span
                              className={`rounded-full px-2.5 py-0.5 text-[11px] font-semibold capitalize ${
                                k.status === "selesai"
                                  ? "bg-emerald-50 text-emerald-700"
                                  : k.status === "disetujui" || k.status === "berjalan"
                                    ? "bg-blue-50 text-blue-700"
                                    : "bg-amber-50 text-amber-700"
                              }`}
                            >
                              {k.status === "disetujui"
                                ? "Disetujui - Siap Dilaksanakan"
                                : k.status.replace("_", " ")}
                            </span>
                          </div>
                          <div className="mt-1.5 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
                            <span className="inline-flex items-center gap-1">
                              <CalendarDays className="h-3.5 w-3.5" />
                              {formatTanggal(k.tanggal_mulai)}
                              {k.tanggal_selesai && k.tanggal_selesai !== k.tanggal_mulai
                                ? ` s.d. ${formatTanggal(k.tanggal_selesai)}`
                                : ""}
                            </span>
                            <span>{getUnitName(k.unit_pengaju_id)}</span>
                            {k.pengaju?.name && <span>Pengaju: {k.pengaju.name}</span>}
                            {k.anggaran && (
                              <span>Anggaran: Rp {Number(k.anggaran).toLocaleString("id-ID")}</span>
                            )}
                          </div>
                        </div>

                        {(k.status === "disetujui" || k.status === "berjalan") && (
                          <button
                            onClick={() => {
                              setEvalTarget(k);
                              setEvalCatatan("");
                              setEvalKeputusan("dilanjutkan_tahun_berikutnya");
                              setEvalRekomendasi("");
                              setEvalPeserta(
                                k.jumlah_peserta !== null && k.jumlah_peserta !== undefined ? String(k.jumlah_peserta) : ""
                              );
                              setEvalDokTautan(k.tautan_dokumentasi ?? "");
                              setEvalDokCatatan(k.catatan_dokumentasi ?? "");
                            }}
                            className="shrink-0 rounded-lg bg-emerald-600 px-3.5 py-2 text-xs font-medium text-white hover:bg-emerald-700"
                          >
                            Isi Laporan Realisasi PIC
                          </button>
                        )}
                        {k.status === "selesai" && (
                          <span className="inline-flex shrink-0 items-center gap-1 rounded-full bg-emerald-50 px-3 py-1 text-xs font-medium text-emerald-700">
                            <CheckCircle2 className="h-3.5 w-3.5" />
                            <span>Selesai Dievaluasi</span>
                          </span>
                        )}
                      </div>

                      {(k.tujuan || k.deskripsi || k.bidang_humas) && (
                        <div className="rounded-lg bg-slate-50 px-3.5 py-2.5 text-xs text-slate-600 space-y-1">
                          {k.bidang_humas && (
                            <p>
                              <span className="font-semibold text-slate-700">Bidang: </span>
                              {getBidangHumasLabel(k.bidang_humas)}
                              {k.lokasi_kegiatan ? ` · Lokasi: ${k.lokasi_kegiatan}` : ""}
                            </p>
                          )}
                          {k.tujuan && (
                            <p>
                              <span className="font-semibold text-slate-700">Tujuan: </span>
                              {k.tujuan}
                            </p>
                          )}
                          {k.deskripsi && (
                            <p>
                              <span className="font-semibold text-slate-700">Kebutuhan/Arahan: </span>
                              {k.deskripsi}
                            </p>
                          )}
                        </div>
                      )}

                      {/* Checklist Aktivitas PIC */}
                      <div className="rounded-lg border border-slate-200 bg-slate-50/50 p-3 space-y-2.5">
                        <div className="flex items-center justify-between gap-2 text-xs">
                          <span className="inline-flex items-center gap-1.5 font-semibold text-slate-700">
                            <ListChecks className="h-3.5 w-3.5 text-blue-600" />
                            Checklist Aktivitas
                          </span>
                          <div className="flex items-center gap-2">
                            <span className="font-medium text-slate-600">
                              {k.checklist_selesai ?? 0}/{k.checklist_total ?? k.checklist?.length ?? 0} ({k.progres_persen ?? 0}%)
                            </span>
                            <div className="h-1.5 w-16 overflow-hidden rounded-full bg-slate-200">
                              <div className="h-full rounded-full bg-emerald-500" style={{ width: `${k.progres_persen ?? 0}%` }} />
                            </div>
                          </div>
                        </div>
                        {(k.checklist?.length ?? 0) > 0 && (
                          <div className="space-y-1.5">
                            {k.checklist!.map((c) => (
                              <div key={c.id} className="flex items-center justify-between gap-2 text-xs">
                                <label className="flex items-center gap-2 cursor-pointer flex-1 min-w-0">
                                  <input
                                    type="checkbox"
                                    checked={c.is_selesai}
                                    disabled={k.status === "selesai"}
                                    onChange={() => handleToggleChecklist(k.id, c.id)}
                                    className="h-3.5 w-3.5 rounded border-slate-300 text-emerald-600"
                                  />
                                  <span className={c.is_selesai ? "line-through text-slate-400" : "text-slate-700"}>
                                    {c.judul_tugas}
                                  </span>
                                  <span className="rounded bg-slate-200/70 px-1.5 py-0.5 text-[10px] capitalize text-slate-600">
                                    {c.tahap.replace("_", " ")}
                                  </span>
                                  {c.batas_waktu && (
                                    <span className="text-[10px] text-slate-400">
                                      ({formatTanggal(c.batas_waktu)})
                                    </span>
                                  )}
                                </label>
                                {k.status !== "selesai" && (
                                  <button
                                    type="button"
                                    onClick={() => handleDeleteChecklistPic(k.id, c.id)}
                                    title="Hapus item"
                                    className="p-1 text-slate-400 hover:text-red-600"
                                  >
                                    <Trash2 className="h-3.5 w-3.5" />
                                  </button>
                                )}
                              </div>
                            ))}
                          </div>
                        )}
                        {k.status !== "selesai" && (
                          <div className="grid grid-cols-1 gap-2 pt-1 sm:grid-cols-12">
                            <input
                              type="text"
                              value={newChecklistMap[k.id]?.judul ?? ""}
                              onChange={(e) =>
                                setNewChecklistMap((prev) => ({
                                  ...prev,
                                  [k.id]: {
                                    judul: e.target.value,
                                    tahap: prev[k.id]?.tahap ?? "pelaksanaan",
                                    batas: prev[k.id]?.batas ?? "",
                                  },
                                }))
                              }
                              placeholder="Tambah item checklist kegiatan..."
                              className="sm:col-span-6 rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs outline-none focus:border-blue-500"
                            />
                            <select
                              value={newChecklistMap[k.id]?.tahap ?? "pelaksanaan"}
                              onChange={(e) =>
                                setNewChecklistMap((prev) => ({
                                  ...prev,
                                  [k.id]: {
                                    judul: prev[k.id]?.judul ?? "",
                                    tahap: e.target.value,
                                    batas: prev[k.id]?.batas ?? "",
                                  },
                                }))
                              }
                              className="sm:col-span-2 rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs outline-none"
                            >
                              <option value="persiapan">Persiapan</option>
                              <option value="pelaksanaan">Pelaksanaan</option>
                              <option value="pasca_kegiatan">Pasca Kegiatan</option>
                            </select>
                            <input
                              type="date"
                              value={newChecklistMap[k.id]?.batas ?? ""}
                              onChange={(e) =>
                                setNewChecklistMap((prev) => ({
                                  ...prev,
                                  [k.id]: {
                                    judul: prev[k.id]?.judul ?? "",
                                    tahap: prev[k.id]?.tahap ?? "pelaksanaan",
                                    batas: e.target.value,
                                  },
                                }))
                              }
                              className="sm:col-span-2 rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs outline-none"
                            />
                            <button
                              type="button"
                              onClick={() => handleAddChecklistPic(k.id)}
                              className="sm:col-span-2 inline-flex items-center justify-center gap-1 rounded-md bg-blue-600 px-2.5 py-1.5 text-xs font-medium text-white hover:bg-blue-700"
                            >
                              <Plus className="h-3 w-3" />
                              <span>Tambah</span>
                            </button>
                          </div>
                        )}
                      </div>

                      {k.catatan_evaluasi && (
                        <div className="rounded-lg border border-emerald-200 bg-emerald-50/70 px-3.5 py-2.5 text-xs text-emerald-800 space-y-1">
                          <div className="flex flex-wrap items-center gap-2">
                            <span className="font-semibold">Laporan Realisasi PIC:</span>
                            {k.keputusan_evaluasi && (
                              <span className="rounded-full bg-white px-2 py-0.5 text-[11px] font-semibold text-emerald-700 border border-emerald-200">
                                {keputusanLabel[k.keputusan_evaluasi] ?? k.keputusan_evaluasi}
                              </span>
                            )}
                          </div>
                          <p>{k.catatan_evaluasi}</p>
                          {k.rekomendasi_tahun_berikutnya && (
                            <p className="text-emerald-700">
                              <span className="font-semibold">Rekomendasi Tahun Berikutnya: </span>
                              {k.rekomendasi_tahun_berikutnya}
                            </p>
                          )}
                        </div>
                      )}
                    </div>
                  ))}
                </div>
              )}
            </div>

            {/* Riwayat Laporan Saya */}
            <div className="rounded-xl border bg-white p-6 shadow-sm">
              <div className="mb-4 flex items-center gap-2">
                <Clock className="h-5 w-5 text-slate-500" strokeWidth={1.75} />
                <h2 className="text-base font-semibold">Riwayat Laporan Internal Saya</h2>
              </div>

              {loading ? (
                <p className="text-sm text-slate-400">Memuat riwayat...</p>
              ) : laporan.length === 0 ? (
                <p className="text-sm text-slate-400">Belum ada laporan internal yang Anda kirimkan.</p>
              ) : (
                <div className="space-y-3">
                  {laporan.map((item) => (
                    <div key={item.id} className="rounded-lg border border-slate-200 p-4 text-sm">
                      <div className="flex items-center justify-between gap-2">
                        <span className="font-semibold text-slate-900">{item.judul_masukan}</span>
                        <span className="rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-medium text-blue-700 capitalize">
                          {item.status_masukan}
                        </span>
                      </div>
                      <p className="mt-1 text-xs text-slate-600">{item.isi_masukan}</p>
                      <div className="mt-2 flex flex-wrap gap-3 text-[11px] text-slate-500">
                        <span>Jenis: {item.jenis_masukan}</span>
                        <span>Prioritas: {item.prioritas}</span>
                        <span>Tindak lanjut: {item.tindak_lanjut?.length ?? 0}</span>
                        <span>Dikirim: {formatTanggalWaktu(item.created_at)}</span>
                      </div>
                      {item.arahan_pimpinan && (
                        <p className="mt-2 rounded bg-amber-50 px-2.5 py-1.5 text-xs text-amber-800">
                          Arahan Pimpinan: {item.arahan_pimpinan}
                        </p>
                      )}
                    </div>
                  ))}
                </div>
              )}
            </div>
          </div>
        </div>

        {/* Modal Evaluasi PIC */}
        {evalTarget && (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div className="w-full max-w-lg rounded-xl bg-white p-6 shadow-lg">
              <h2 className="mb-1 text-lg font-bold text-slate-900">Laporan Realisasi & Evaluasi PIC</h2>
              <p className="mb-4 text-xs text-slate-500">{evalTarget.nama_kegiatan}</p>
              <form onSubmit={handleEvaluasiPic} className="space-y-4 text-sm">
                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">
                    Keputusan Evaluasi Tahunan
                  </label>
                  <select
                    value={evalKeputusan}
                    onChange={(e) => setEvalKeputusan(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500"
                  >
                    <option value="dilanjutkan_tahun_berikutnya">Dilanjutkan Tahun Berikutnya</option>
                    <option value="dilanjutkan_dengan_perbaikan">Dilanjutkan dengan Perbaikan</option>
                    <option value="tidak_dilanjutkan">Tidak Dilanjutkan</option>
                  </select>
                </div>

                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">
                    Catatan Realisasi & Hasil Pelaksanaan
                  </label>
                  <textarea
                    required
                    rows={3}
                    value={evalCatatan}
                    onChange={(e) => setEvalCatatan(e.target.value)}
                    placeholder="Tuliskan hasil pelaksanaan, jumlah peserta, kendala, atau evaluasi kegiatan..."
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-emerald-500"
                  />
                </div>

                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">
                    Rekomendasi untuk Tahun Berikutnya (Opsional)
                  </label>
                  <textarea
                    rows={2}
                    value={evalRekomendasi}
                    onChange={(e) => setEvalRekomendasi(e.target.value)}
                    placeholder="Saran perbaikan teknis, jadwal, atau anggaran untuk acuan perencanaan tahun depan..."
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-emerald-500"
                  />
                </div>

                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                  <div>
                    <label className="mb-1 block text-xs font-semibold text-slate-700">
                      Jumlah Peserta (Opsional)
                    </label>
                    <input
                      type="number"
                      min={0}
                      value={evalPeserta}
                      onChange={(e) => setEvalPeserta(e.target.value)}
                      placeholder="Contoh: 100"
                      className="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-emerald-500"
                    />
                  </div>
                  <div>
                    <label className="mb-1 block text-xs font-semibold text-slate-700">
                      Tautan Dokumentasi (Opsional)
                    </label>
                    <input
                      value={evalDokTautan}
                      onChange={(e) => setEvalDokTautan(e.target.value)}
                      placeholder="https://drive.google.com/..."
                      className="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-emerald-500"
                    />
                  </div>
                </div>

                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">
                    Catatan Dokumentasi (Opsional)
                  </label>
                  <input
                    value={evalDokCatatan}
                    onChange={(e) => setEvalDokCatatan(e.target.value)}
                    placeholder="Ringkasan foto/video/notulensi kegiatan..."
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-emerald-500"
                  />
                </div>

                <div className="flex justify-end gap-2">
                  <button
                    type="button"
                    onClick={() => setEvalTarget(null)}
                    className="rounded-lg border border-slate-300 px-4 py-2 hover:bg-slate-50"
                  >
                    Batal
                  </button>
                  <button
                    type="submit"
                    className="rounded-lg bg-emerald-600 px-4 py-2 font-medium text-white hover:bg-emerald-700"
                  >
                    Simpan Realisasi
                  </button>
                </div>
              </form>
            </div>
          </div>
        )}
      </main>
    </div>
  );
}
