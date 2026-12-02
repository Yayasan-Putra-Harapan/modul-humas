"use client";

import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { Plus, Trash2 } from "lucide-react";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

function getXsrfToken(): string {
  if (typeof document === "undefined") return "";
  const match = document.cookie.split("; ").find((r) => r.startsWith("XSRF-TOKEN="));
  return match ? decodeURIComponent(match.substring("XSRF-TOKEN=".length)) : "";
}

type UnitOption = { id: number; nama_unit: string };
type PertanyaanForm = { id: string; teks: string; tipe: "rating" | "teks" };

export default function TambahSurveiPage() {
  const router = useRouter();
  const [userRole, setUserRole] = useState("");
  const [units, setUnits] = useState<UnitOption[]>([]);

  const [judul, setJudul] = useState("");
  const [deskripsi, setDeskripsi] = useState("");
  const [unitId, setUnitId] = useState("");
  const [status, setStatus] = useState("aktif");
  const [tanggalMulai, setTanggalMulai] = useState(() => new Date().toISOString().slice(0, 10));
  const [tanggalSelesai, setTanggalSelesai] = useState("");
  const [pertanyaan, setPertanyaan] = useState<PertanyaanForm[]>([
    { id: "q1", teks: "Bagaimana kecepatan respon layanan Humas?", tipe: "rating" },
    { id: "q2", teks: "Saran perbaikan untuk layanan sekolah:", tipe: "teks" },
  ]);

  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    Promise.all([
      fetch(`${API}/api/user`, { credentials: "include", headers: { Accept: "application/json" } }).then((r) => (r.ok ? r.json() : null)),
      fetch(`${API}/api/mdm/units`, { credentials: "include", headers: { Accept: "application/json" } }).then((r) => (r.ok ? r.json() : null)),
    ]).then(([u, un]) => {
      if (u?.role) setUserRole(u.role);
      if (un?.data) setUnits(un.data);
    });
  }, []);

  function addPertanyaan() {
    const nextIdx = pertanyaan.length + 1;
    setPertanyaan([...pertanyaan, { id: `q${Date.now()}_${nextIdx}`, teks: "", tipe: "rating" }]);
  }

  function removePertanyaan(id: string) {
    if (pertanyaan.length <= 1) return;
    setPertanyaan(pertanyaan.filter((p) => p.id !== id));
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setSaving(true);
    setError(null);
    try {
      const r = await fetch(`${API}/api/survei`, {
        method: "POST",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
        body: JSON.stringify({
          judul,
          deskripsi: deskripsi || null,
          unit_id: userRole === "humas_unit" ? undefined : (unitId ? Number(unitId) : null),
          status,
          tanggal_mulai: tanggalMulai || null,
          tanggal_selesai: tanggalSelesai || null,
          pertanyaan,
        }),
      });
      const json = await r.json();
      if (!r.ok) throw new Error(json.message || "Gagal membuat survei.");
      router.push(`/survei/${json.data.id}`);
    } catch (err) {
      setError(err instanceof Error ? err.message : "Terjadi kesalahan.");
    } finally {
      setSaving(false);
    }
  }

  return (
    <div className="min-h-screen bg-slate-50 text-slate-800 md:flex">
      <AppSidebar />
      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-6">
          <Link href="/survei" className="text-sm text-slate-500 hover:text-slate-800">← Kembali ke Daftar Survei</Link>
          <h1 className="mt-3 text-2xl font-bold text-slate-900">Buat Survei Kepuasan</h1>
        </div>

        <form onSubmit={handleSubmit} className="max-w-3xl space-y-6">
          {error && <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{error}</div>}
          <section className="rounded-xl border border-slate-200 bg-white p-6 space-y-4 shadow-sm">
            <div>
              <label className="mb-1.5 block text-sm font-medium">Judul Survei</label>
              <input required value={judul} onChange={(e) => setJudul(e.target.value)} placeholder="Contoh: Survei Kepuasan Layanan Orang Tua" className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm" />
            </div>
            <div>
              <label className="mb-1.5 block text-sm font-medium">Deskripsi</label>
              <textarea rows={2} value={deskripsi} onChange={(e) => setDeskripsi(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm" />
            </div>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
              {userRole !== "humas_unit" && units.length > 0 && (
                <div>
                  <label className="mb-1.5 block text-sm font-medium">Cakupan Unit (MDM)</label>
                  <select value={unitId} onChange={(e) => setUnitId(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">Tingkat Yayasan</option>
                    {units.map((u) => <option key={u.id} value={u.id}>{u.nama_unit}</option>)}
                  </select>
                </div>
              )}
              <div>
                <label className="mb-1.5 block text-sm font-medium">Tanggal Mulai</label>
                <input type="date" value={tanggalMulai} onChange={(e) => setTanggalMulai(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
              </div>
              <div>
                <label className="mb-1.5 block text-sm font-medium">Tanggal Selesai</label>
                <input type="date" value={tanggalSelesai} onChange={(e) => setTanggalSelesai(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
              </div>
            </div>
            <div>
              <label className="mb-1.5 block text-sm font-medium">Status</label>
              <select value={status} onChange={(e) => setStatus(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm sm:w-48">
                <option value="aktif">Aktif</option>
                <option value="draft">Draft</option>
              </select>
            </div>
          </section>

          <section className="rounded-xl border border-slate-200 bg-white p-6 space-y-4 shadow-sm">
            <div className="flex items-center justify-between">
              <h2 className="text-base font-semibold">Daftar Pertanyaan</h2>
              <button type="button" onClick={addPertanyaan} className="inline-flex items-center gap-1 rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-medium text-white">
                <Plus className="h-3.5 w-3.5" />
                <span>Tambah Pertanyaan</span>
              </button>
            </div>
            {pertanyaan.map((p, idx) => (
              <div key={p.id} className="flex flex-col sm:flex-row gap-2 rounded-lg border border-slate-200 bg-slate-50 p-3">
                <span className="text-xs font-semibold text-slate-500 pt-2">{idx + 1}.</span>
                <input
                  required
                  value={p.teks}
                  onChange={(e) => {
                    const copy = [...pertanyaan];
                    copy[idx].teks = e.target.value;
                    setPertanyaan(copy);
                  }}
                  placeholder="Tulis pertanyaan survei..."
                  className="flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                />
                <select
                  value={p.tipe}
                  onChange={(e) => {
                    const copy = [...pertanyaan];
                    copy[idx].tipe = e.target.value as "rating" | "teks";
                    setPertanyaan(copy);
                  }}
                  className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs"
                >
                  <option value="rating">Rating (1–5)</option>
                  <option value="teks">Isian Teks</option>
                </select>
                {pertanyaan.length > 1 && (
                  <button type="button" onClick={() => removePertanyaan(p.id)} className="text-red-500 px-2">
                    <Trash2 className="h-4 w-4" />
                  </button>
                )}
              </div>
            ))}
          </section>

          <div className="flex justify-end gap-3">
            <Link href="/survei" className="rounded-lg border px-4 py-2 text-sm">Batal</Link>
            <button type="submit" disabled={saving} className="rounded-lg bg-blue-600 px-5 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">
              {saving ? "Menyimpan..." : "Simpan Survei"}
            </button>
          </div>
        </form>
      </main>
    </div>
  );
}
