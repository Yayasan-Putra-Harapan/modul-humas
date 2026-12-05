"use client";

import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { useParams, useRouter } from "next/navigation";
import { useEffect, useState } from "react";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

function getXsrfToken(): string {
  if (typeof document === "undefined") return "";
  const match = document.cookie.split("; ").find((r) => r.startsWith("XSRF-TOKEN="));
  return match ? decodeURIComponent(match.substring("XSRF-TOKEN=".length)) : "";
}

export default function EditInteraksiPage() {
  const params = useParams();
  const router = useRouter();
  const id = params.id as string;

  const [tanggal, setTanggal] = useState("");
  const [jenis, setJenis] = useState("Konsultasi");
  const [topik, setTopik] = useState("");
  const [sumber, setSumber] = useState("Tatap Muka");
  const [deskripsi, setDeskripsi] = useState("");
  const [status, setStatus] = useState("tercatat");
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    fetch(`${API}/api/interaksi/${id}`, {
      credentials: "include",
      headers: { Accept: "application/json" },
    })
      .then((r) => (r.ok ? r.json() : null))
      .then((json) => {
        const d = json?.data;
        if (d) {
          setTanggal(d.tanggal_interaksi ? d.tanggal_interaksi.replace(" ", "T").slice(0, 16) : "");
          setJenis(d.jenis_interaksi ?? "Konsultasi");
          setTopik(d.topik_interaksi ?? "");
          setSumber(d.sumber_interaksi ?? "Tatap Muka");
          setDeskripsi(d.deskripsi ?? "");
          setStatus(d.status ?? "tercatat");
        }
      })
      .finally(() => setLoading(false));
  }, [id]);

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setSaving(true);
    setError(null);
    try {
      const r = await fetch(`${API}/api/interaksi/${id}`, {
        method: "PUT",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
        body: JSON.stringify({
          tanggal_interaksi: tanggal,
          jenis_interaksi: jenis,
          topik_interaksi: topik,
          sumber_interaksi: sumber,
          deskripsi: deskripsi || null,
          status,
        }),
      });
      const json = await r.json();
      if (!r.ok) throw new Error(json.message || "Gagal memperbarui interaksi.");
      router.push(`/interaksi/${id}`);
    } catch (err) {
      setError(err instanceof Error ? err.message : "Terjadi kesalahan.");
    } finally {
      setSaving(false);
    }
  }

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex">
      <AppSidebar />
      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-6">
          <Link href={`/interaksi/${id}`} className="mb-3 inline-block text-sm text-slate-500 hover:text-blue-600">
            ← Kembali ke Detail Interaksi
          </Link>
          <h1 className="text-2xl font-bold text-slate-800">Edit Interaksi</h1>
          <p className="mt-1 text-sm text-slate-500">Perbarui catatan interaksi stakeholder.</p>
        </div>

        <div className="max-w-4xl rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
          {loading ? (
            <p className="text-sm text-slate-400">Memuat data...</p>
          ) : (
            <form onSubmit={handleSubmit} className="space-y-5">
              {error && <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{error}</div>}
              <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                <div>
                  <label className="mb-1.5 block text-sm font-medium">Tanggal & Waktu</label>
                  <input type="datetime-local" required value={tanggal} onChange={(e) => setTanggal(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div>
                  <label className="mb-1.5 block text-sm font-medium">Status Interaksi</label>
                  <select value={status} onChange={(e) => setStatus(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="tercatat">Tercatat</option>
                    <option value="perlu_tindak_lanjut">Perlu Tindak Lanjut</option>
                    <option value="selesai">Selesai</option>
                  </select>
                </div>
              </div>
              <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                <div>
                  <label className="mb-1.5 block text-sm font-medium">Jenis Interaksi</label>
                  <input required value={jenis} onChange={(e) => setJenis(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div>
                  <label className="mb-1.5 block text-sm font-medium">Sumber Interaksi</label>
                  <input required value={sumber} onChange={(e) => setSumber(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>
              </div>
              <div>
                <label className="mb-1.5 block text-sm font-medium">Topik Interaksi</label>
                <input required value={topik} onChange={(e) => setTopik(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
              </div>
              <div>
                <label className="mb-1.5 block text-sm font-medium">Deskripsi</label>
                <textarea rows={4} value={deskripsi} onChange={(e) => setDeskripsi(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
              </div>
              <div className="flex justify-end gap-3 pt-2">
                <Link href={`/interaksi/${id}`} className="rounded-lg border px-4 py-2 text-sm">Batal</Link>
                <button type="submit" disabled={saving} className="rounded-lg bg-blue-600 px-5 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">
                  {saving ? "Menyimpan..." : "Simpan Perubahan"}
                </button>
              </div>
            </form>
          )}
        </div>
      </main>
    </div>
  );
}
