"use client";

import { useCallback, useEffect, useState } from "react";
import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { useParams } from "next/navigation";
import { useMdmUnits } from "@/lib/use-mdm-units";
import { formatTanggal } from "@/lib/format-date";
import { CheckCircle2, XCircle, Send, ClipboardCheck, History, ListChecks, Plus, Trash2 } from "lucide-react";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

function getXsrfToken(): string {
  if (typeof document === "undefined") return "";
  const match = document.cookie.split("; ").find((r) => r.startsWith("XSRF-TOKEN="));
  return match ? decodeURIComponent(match.substring("XSRF-TOKEN=".length)) : "";
}

type ChecklistItem = {
  id: number;
  perencanaan_id: number;
  judul_tugas: string;
  tahap: "persiapan" | "pelaksanaan" | "pasca_kegiatan";
  penanggung_jawab: string | null;
  batas_waktu: string | null;
  is_selesai: boolean;
  selesai_pada: string | null;
  catatan: string | null;
  diselesaikan_oleh?: { id: number; name: string } | null;
};

type PersetujuanItem = {
  id: number;
  peran_pejabat: string;
  unit_id: number | null;
  status_persetujuan: string;
  catatan: string | null;
  tanggal_persetujuan: string | null;
  pejabat?: { id: number; name: string; role: string } | null;
};

type PerencanaanDetail = {
  id: number;
  nama_kegiatan: string;
  tujuan: string | null;
  lingkup: string;
  tahun_perencanaan: number;
  unit_pengaju_id: number | null;
  unit_terlibat_ids: number[] | null;
  tanggal_mulai: string;
  tanggal_selesai: string | null;
  pic_name: string | null;
  pic_user_id?: number | null;
  anggaran: string | null;
  deskripsi: string | null;
  status: string;
  catatan_evaluasi: string | null;
  keputusan_evaluasi: string | null;
  rekomendasi_tahun_berikutnya: string | null;
  checklist_total?: number;
  checklist_selesai?: number;
  progres_persen?: number;
  checklist?: ChecklistItem[];
  pengaju?: { name: string } | null;
  persetujuan?: PersetujuanItem[];
  referensi?: {
    id: number;
    nama_kegiatan: string;
    tahun_perencanaan: number;
    keputusan_evaluasi: string | null;
    rekomendasi_tahun_berikutnya: string | null;
  } | null;
};

const keputusanLabel: Record<string, { label: string; cls: string }> = {
  dilanjutkan_tahun_berikutnya: {
    label: "Dilanjutkan Tahun Berikutnya",
    cls: "bg-emerald-50 text-emerald-700 border-emerald-200",
  },
  dilanjutkan_dengan_perbaikan: {
    label: "Dilanjutkan dengan Perbaikan",
    cls: "bg-amber-50 text-amber-700 border-amber-200",
  },
  tidak_dilanjutkan: {
    label: "Tidak Dilanjutkan",
    cls: "bg-red-50 text-red-700 border-red-200",
  },
};

const tahapLabel: Record<string, { label: string; cls: string }> = {
  persiapan: { label: "Persiapan", cls: "bg-slate-100 text-slate-700" },
  pelaksanaan: { label: "Pelaksanaan", cls: "bg-blue-100 text-blue-700" },
  pasca_kegiatan: { label: "Pasca Kegiatan", cls: "bg-purple-100 text-purple-700" },
};

export default function DetailPerencanaanPage() {
  const params = useParams();
  const id = params.id as string;
  const { getUnitName } = useMdmUnits();

  const [item, setItem] = useState<PerencanaanDetail | null>(null);
  const [permissions, setPermissions] = useState<string[]>([]);
  const [userId, setUserId] = useState<number | null>(null);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [catatan, setCatatan] = useState("");
  const [showReject, setShowReject] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);

  // Checklist aktivitas form state
  const [newTugas, setNewTugas] = useState("");
  const [newTahap, setNewTahap] = useState<"persiapan" | "pelaksanaan" | "pasca_kegiatan">("persiapan");
  const [newPj, setNewPj] = useState("");
  const [newBatas, setNewBatas] = useState("");
  const [checklistBusy, setChecklistBusy] = useState(false);

  const loadData = useCallback(async () => {
    setLoading(true);
    try {
      const [uRes, pRes] = await Promise.all([
        fetch(`${API}/api/user`, { credentials: "include", headers: { Accept: "application/json" } }),
        fetch(`${API}/api/perencanaan/${id}`, { credentials: "include", headers: { Accept: "application/json" } }),
      ]);
      if (uRes.ok) {
        const u = await uRes.json();
        setPermissions(u.permissions ?? []);
        setUserId(u.id ?? null);
      }
      if (pRes.ok) {
        const d = await pRes.json();
        setItem(d.data);
      }
    } finally {
      setLoading(false);
    }
  }, [id]);

  useEffect(() => {
    loadData();
  }, [loadData]);

  async function submitApproval() {
    setBusy(true);
    setNotice(null);
    const r = await fetch(`${API}/api/perencanaan/${id}/submit`, {
      method: "POST",
      credentials: "include",
      headers: { Accept: "application/json", "X-XSRF-TOKEN": getXsrfToken() },
    });
    const j = await r.json();
    setNotice(j.message ?? "Diajukan.");
    setBusy(false);
    loadData();
  }

  async function handleSetujui() {
    setBusy(true);
    setNotice(null);
    const r = await fetch(`${API}/api/perencanaan/${id}/setujui`, {
      method: "PUT",
      credentials: "include",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "X-XSRF-TOKEN": getXsrfToken(),
      },
      body: JSON.stringify({ catatan: catatan || undefined }),
    });
    const j = await r.json();
    setNotice(j.message);
    setCatatan("");
    setBusy(false);
    loadData();
  }

  async function handleTolak(e: React.FormEvent) {
    e.preventDefault();
    setBusy(true);
    setNotice(null);
    const r = await fetch(`${API}/api/perencanaan/${id}/tolak`, {
      method: "PUT",
      credentials: "include",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "X-XSRF-TOKEN": getXsrfToken(),
      },
      body: JSON.stringify({ catatan }),
    });
    const j = await r.json();
    setNotice(j.message);
    setShowReject(false);
    setCatatan("");
    setBusy(false);
    loadData();
  }

  async function handleAddChecklist(e: React.FormEvent) {
    e.preventDefault();
    if (!newTugas.trim()) return;
    setChecklistBusy(true);
    setNotice(null);
    try {
      const r = await fetch(`${API}/api/perencanaan/${id}/checklist`, {
        method: "POST",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
        body: JSON.stringify({
          judul_tugas: newTugas.trim(),
          tahap: newTahap,
          penanggung_jawab: newPj.trim() || undefined,
          batas_waktu: newBatas || undefined,
        }),
      });
      const j = await r.json();
      if (r.ok) {
        setNewTugas("");
        setNewPj("");
        setNewBatas("");
        setNotice(j.message ?? "Item checklist ditambahkan.");
        loadData();
      } else {
        setNotice(j.message ?? "Gagal menambah item checklist.");
      }
    } finally {
      setChecklistBusy(false);
    }
  }

  async function handleToggleChecklist(checklistId: number) {
    setChecklistBusy(true);
    try {
      const r = await fetch(`${API}/api/perencanaan/${id}/checklist/${checklistId}/toggle`, {
        method: "PUT",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
      });
      const j = await r.json();
      if (r.ok) {
        loadData();
      } else {
        setNotice(j.message ?? "Gagal mengubah status checklist.");
      }
    } finally {
      setChecklistBusy(false);
    }
  }

  async function handleDeleteChecklist(checklistId: number) {
    setChecklistBusy(true);
    try {
      const r = await fetch(`${API}/api/perencanaan/${id}/checklist/${checklistId}`, {
        method: "DELETE",
        credentials: "include",
        headers: {
          Accept: "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
      });
      const j = await r.json();
      if (r.ok) {
        setNotice(j.message ?? "Item checklist dihapus.");
        loadData();
      } else {
        setNotice(j.message ?? "Gagal menghapus item checklist.");
      }
    } finally {
      setChecklistBusy(false);
    }
  }

  if (loading) {
    return (
      <div className="min-h-screen bg-[#f6f8fc] md:flex">
        <AppSidebar />
        <main className="flex-1 p-8 text-center text-slate-400">Memuat detail perencanaan...</main>
      </div>
    );
  }

  if (!item) {
    return (
      <div className="min-h-screen bg-[#f6f8fc] md:flex">
        <AppSidebar />
        <main className="flex-1 p-8">
          <h1 className="text-xl font-bold text-red-600">Perencanaan tidak ditemukan atau akses ditolak.</h1>
          <Link href="/perencanaan-kegiatan" className="mt-4 inline-block text-sm text-blue-600 hover:underline">
            ← Kembali ke daftar perencanaan
          </Link>
        </main>
      </div>
    );
  }

  const canSubmit = permissions.includes("perencanaan.submit") && ["draft", "ditolak"].includes(item.status);
  const canEvaluate = permissions.includes("perencanaan.evaluate") && ["disetujui", "berjalan"].includes(item.status);
  const canManageChecklist = (permissions.includes("perencanaan.update") || (userId !== null && item.pic_user_id === userId)) && item.status !== "selesai";
  const checklistItems = item.checklist ?? [];
  const checklistTotal = item.checklist_total ?? checklistItems.length;
  const checklistDone = item.checklist_selesai ?? checklistItems.filter((c) => c.is_selesai).length;
  const progresPersen = item.progres_persen ?? (checklistTotal > 0 ? Math.round((checklistDone / checklistTotal) * 100) : 0);
  const myPendingApproval = item.persetujuan?.find(
    (p) => p.pejabat?.id === userId && p.status_persetujuan === "menunggu"
  );

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex">
      <AppSidebar />

      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-6">
          <Link href="/perencanaan-kegiatan" className="text-sm text-blue-600 hover:underline">
            ← Kembali ke Perencanaan Kegiatan
          </Link>

          <div className="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
              <h1 className="text-2xl font-bold text-[#0b1f4b]">{item.nama_kegiatan}</h1>
              <p className="mt-1 text-sm text-slate-500">
                Tahun {item.tahun_perencanaan} · {getUnitName(item.unit_pengaju_id)} · Pengaju: {item.pengaju?.name ?? "-"}
              </p>
            </div>
            <div className="flex flex-wrap items-center gap-2">
              <span className="rounded-full bg-slate-200 px-3 py-1 text-xs font-semibold uppercase text-slate-700">
                {item.status.replace("_", " ")}
              </span>
              {canSubmit && (
                <button
                  disabled={busy}
                  onClick={submitApproval}
                  className="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-700"
                >
                  <Send className="h-3.5 w-3.5" />
                  <span>Ajukan Persetujuan</span>
                </button>
              )}
              {canEvaluate && (
                <Link
                  href={`/perencanaan-kegiatan/${item.id}/evaluasi`}
                  className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700"
                >
                  <ClipboardCheck className="h-3.5 w-3.5" />
                  <span>Isi Evaluasi & Checklist Tahunan</span>
                </Link>
              )}
            </div>
          </div>
        </div>

        {notice && (
          <div className="mb-5 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800">
            {notice}
          </div>
        )}

        <div className="max-w-5xl space-y-6">
          {item.referensi && (
            <div className="rounded-xl border border-blue-200 bg-blue-50/70 p-4 text-sm">
              <div className="flex items-center gap-2 font-semibold text-blue-900">
                <History className="h-4 w-4" />
                <span>Mengacu pada Kegiatan Tahun {item.referensi.tahun_perencanaan}: {item.referensi.nama_kegiatan}</span>
              </div>
              {item.referensi.rekomendasi_tahun_berikutnya && (
                <p className="mt-1 text-xs text-blue-800">
                  <strong>Rekomendasi sebelumnya:</strong> {item.referensi.rekomendasi_tahun_berikutnya}
                </p>
              )}
            </div>
          )}

          <section className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 className="mb-4 text-base font-semibold text-slate-900">Informasi Kegiatan</h2>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 text-sm">
              <div>
                <p className="text-slate-500">Lingkup</p>
                <p className="mt-1 font-medium capitalize">{item.lingkup.replace("_", " ")}</p>
              </div>
              <div>
                <p className="text-slate-500">Tanggal Pelaksanaan</p>
                <p className="mt-1 font-medium">
                  {item.tanggal_selesai && item.tanggal_selesai !== item.tanggal_mulai
                    ? `${formatTanggal(item.tanggal_mulai)} s.d. ${formatTanggal(item.tanggal_selesai)}`
                    : formatTanggal(item.tanggal_mulai)}
                </p>
              </div>
              <div>
                <p className="text-slate-500">PIC Kegiatan</p>
                <p className="mt-1 font-medium">{item.pic_name ?? "-"}</p>
              </div>
              <div>
                <p className="text-slate-500">Anggaran</p>
                <p className="mt-1 font-medium">
                  {item.anggaran ? `Rp ${Number(item.anggaran).toLocaleString("id-ID")}` : "-"}
                </p>
              </div>
              <div className="sm:col-span-2">
                <p className="text-slate-500">Tujuan</p>
                <p className="mt-1 text-slate-700">{item.tujuan || "-"}</p>
              </div>
              <div className="sm:col-span-2">
                <p className="text-slate-500">Deskripsi & Kebutuhan</p>
                <p className="mt-1 text-slate-700">{item.deskripsi || "-"}</p>
              </div>
            </div>
          </section>

          {/* Checklist Aktivitas & Progres Pelaksanaan */}
          <section className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <div className="mb-4 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
              <div className="flex items-center gap-2">
                <ListChecks className="h-5 w-5 text-blue-600" />
                <div>
                  <h2 className="text-base font-semibold text-slate-900">Checklist Aktivitas & Progres Pelaksanaan</h2>
                  <p className="text-xs text-slate-500">
                    Pantau tahapan persiapan, pelaksanaan, dan pasca kegiatan secara real-time.
                  </p>
                </div>
              </div>
              <div className="flex items-center gap-3">
                <span className="text-xs font-semibold text-slate-600">
                  {checklistDone}/{checklistTotal} selesai ({progresPersen}%)
                </span>
                <div className="h-2.5 w-32 overflow-hidden rounded-full bg-slate-100">
                  <div
                    className="h-full rounded-full bg-emerald-500 transition-all"
                    style={{ width: `${progresPersen}%` }}
                  />
                </div>
              </div>
            </div>

            {checklistItems.length === 0 ? (
              <p className="rounded-lg border border-dashed border-slate-200 p-4 text-center text-sm text-slate-400">
                Belum ada item checklist aktivitas untuk kegiatan ini.
              </p>
            ) : (
              <div className="space-y-2.5">
                {checklistItems.map((c) => {
                  const badge = tahapLabel[c.tahap] ?? tahapLabel.persiapan;
                  return (
                    <div
                      key={c.id}
                      className={`flex flex-col gap-2 rounded-lg border p-3.5 text-sm sm:flex-row sm:items-center sm:justify-between ${
                        c.is_selesai ? "border-emerald-200 bg-emerald-50/40" : "border-slate-200 bg-slate-50/50"
                      }`}
                    >
                      <label className="flex items-start gap-3 cursor-pointer flex-1">
                        <input
                          type="checkbox"
                          checked={c.is_selesai}
                          disabled={!canManageChecklist || checklistBusy}
                          onChange={() => handleToggleChecklist(c.id)}
                          className="mt-1 h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 disabled:cursor-not-allowed"
                        />
                        <div className="min-w-0 flex-1">
                          <div className="flex flex-wrap items-center gap-2">
                            <span className={`font-medium ${c.is_selesai ? "line-through text-slate-400" : "text-slate-900"}`}>
                              {c.judul_tugas}
                            </span>
                            <span className={`rounded-full px-2 py-0.5 text-[11px] font-medium ${badge.cls}`}>
                              {badge.label}
                            </span>
                          </div>
                          <div className="mt-1 flex flex-wrap gap-x-4 gap-y-0.5 text-xs text-slate-500">
                            {c.penanggung_jawab && <span>PJ: {c.penanggung_jawab}</span>}
                            {c.batas_waktu && <span>Target: {formatTanggal(c.batas_waktu)}</span>}
                            {c.is_selesai && c.diselesaikan_oleh?.name && (
                              <span className="text-emerald-700">✓ Selesai oleh {c.diselesaikan_oleh.name}</span>
                            )}
                          </div>
                        </div>
                      </label>

                      {canManageChecklist && (
                        <button
                          type="button"
                          disabled={checklistBusy}
                          onClick={() => handleDeleteChecklist(c.id)}
                          title="Hapus item"
                          className="self-end sm:self-center rounded-lg p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600"
                        >
                          <Trash2 className="h-4 w-4" />
                        </button>
                      )}
                    </div>
                  );
                })}
              </div>
            )}

            {canManageChecklist && (
              <form onSubmit={handleAddChecklist} className="mt-4 grid grid-cols-1 gap-2.5 border-t border-slate-100 pt-4 sm:grid-cols-12">
                <input
                  required
                  value={newTugas}
                  onChange={(e) => setNewTugas(e.target.value)}
                  placeholder="Tambah item checklist (mis. Siapkan spanduk & daftar hadir)..."
                  className="sm:col-span-5 rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500"
                />
                <select
                  value={newTahap}
                  onChange={(e) => setNewTahap(e.target.value as "persiapan" | "pelaksanaan" | "pasca_kegiatan")}
                  className="sm:col-span-2 rounded-lg border border-slate-300 px-2.5 py-2 text-sm outline-none focus:border-blue-500"
                >
                  <option value="persiapan">Persiapan</option>
                  <option value="pelaksanaan">Pelaksanaan</option>
                  <option value="pasca_kegiatan">Pasca Kegiatan</option>
                </select>
                <input
                  value={newPj}
                  onChange={(e) => setNewPj(e.target.value)}
                  placeholder="PJ (opsional)"
                  className="sm:col-span-2 rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500"
                />
                <input
                  type="date"
                  value={newBatas}
                  onChange={(e) => setNewBatas(e.target.value)}
                  className="sm:col-span-2 rounded-lg border border-slate-300 px-2.5 py-2 text-sm outline-none focus:border-blue-500"
                />
                <button
                  type="submit"
                  disabled={checklistBusy}
                  className="sm:col-span-1 inline-flex items-center justify-center gap-1 rounded-lg bg-blue-600 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50"
                >
                  <Plus className="h-4 w-4" />
                  <span className="sm:hidden">Tambah</span>
                </button>
              </form>
            )}
          </section>

          {/* Alur Persetujuan Pimpinan */}
          <section className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 className="mb-4 text-base font-semibold text-slate-900">Daftar Persetujuan Pimpinan</h2>
            {!item.persetujuan || item.persetujuan.length === 0 ? (
              <p className="text-sm text-slate-400">Belum diajukan persetujuan pimpinan.</p>
            ) : (
              <div className="space-y-3">
                {item.persetujuan.map((p) => (
                  <div key={p.id} className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 rounded-lg border border-slate-100 bg-slate-50 p-3.5 text-sm">
                    <div>
                      <p className="font-semibold text-slate-900">
                        {p.pejabat?.name ?? "-"} ({p.peran_pejabat.replace("_", " ")})
                      </p>
                      {p.catatan && <p className="text-xs text-slate-600 mt-0.5">Catatan: {p.catatan}</p>}
                    </div>
                    <span className={`w-fit rounded-full px-3 py-1 text-xs font-semibold capitalize ${
                      p.status_persetujuan === "disetujui"
                        ? "bg-emerald-100 text-emerald-700"
                        : p.status_persetujuan === "ditolak"
                          ? "bg-red-100 text-red-700"
                          : "bg-amber-100 text-amber-700"
                    }`}>
                      {p.status_persetujuan}
                    </span>
                  </div>
                ))}
              </div>
            )}

            {myPendingApproval && (
              <div className="mt-5 border-t border-slate-100 pt-4 space-y-3">
                <textarea
                  value={catatan}
                  onChange={(e) => setCatatan(e.target.value)}
                  placeholder="Catatan persetujuan / penolakan..."
                  rows={2}
                  className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
                <div className="flex flex-wrap gap-2">
                  <button
                    disabled={busy}
                    onClick={handleSetujui}
                    className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700"
                  >
                    <CheckCircle2 className="h-4 w-4" />
                    <span>Setujui Perencanaan</span>
                  </button>
                  <button
                    type="button"
                    onClick={() => setShowReject(!showReject)}
                    className="inline-flex items-center gap-1.5 rounded-lg border border-red-300 px-4 py-2 text-xs font-semibold text-red-600 hover:bg-red-50"
                  >
                    <XCircle className="h-4 w-4" />
                    <span>Tolak Perencanaan</span>
                  </button>
                </div>
                {showReject && (
                  <form onSubmit={handleTolak} className="pt-2">
                    <button
                      type="submit"
                      disabled={busy || !catatan.trim()}
                      className="rounded-lg bg-red-600 px-4 py-2 text-xs font-semibold text-white disabled:opacity-50"
                    >
                      Konfirmasi Penolakan (wajib isi catatan di atas)
                    </button>
                  </form>
                )}
              </div>
            )}
          </section>

          {/* Hasil Evaluasi & Checklist Tahunan */}
          <section className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 className="mb-3 text-base font-semibold text-slate-900">Evaluasi & Rekomendasi Tahun Berikutnya</h2>
            {item.catatan_evaluasi ? (
              <div className="space-y-3 text-sm">
                {item.keputusan_evaluasi && keputusanLabel[item.keputusan_evaluasi] && (
                  <div>
                    <span className={`inline-flex rounded-full border px-3 py-1 text-xs font-semibold ${keputusanLabel[item.keputusan_evaluasi].cls}`}>
                      Checklist: {keputusanLabel[item.keputusan_evaluasi].label}
                    </span>
                  </div>
                )}
                <div>
                  <p className="text-slate-500">Catatan Evaluasi</p>
                  <p className="mt-1 text-slate-800">{item.catatan_evaluasi}</p>
                </div>
                {item.rekomendasi_tahun_berikutnya && (
                  <div className="rounded-lg bg-slate-50 p-3.5 border border-slate-100">
                    <p className="text-xs font-semibold text-slate-600">Rekomendasi Tahun Berikutnya</p>
                    <p className="mt-1 text-slate-800">{item.rekomendasi_tahun_berikutnya}</p>
                  </div>
                )}
              </div>
            ) : (
              <p className="text-sm text-slate-400">Belum ada catatan evaluasi untuk kegiatan ini.</p>
            )}
          </section>
        </div>
      </main>
    </div>
  );
}
