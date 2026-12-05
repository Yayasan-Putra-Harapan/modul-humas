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

export default function TambahTindakLanjutPage() {
  const params = useParams();
  const router = useRouter();
  const id = params.id as string;

  const [judul, setJudul] = useState("");
  const [isi, setIsi] = useState("");
  const [tanggal, setTanggal] = useState(() => new Date().toISOString().slice(0, 16));
  const [deskripsi, setDeskripsi] = useState("");
  const [hasil, setHasil] = useState("");
  const [status, setStatus] = useState("selesai");
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    fetch(`${API}/api/masukan/${id}`, {
      credentials: "include",
      headers: { Accept: "application/json" },
    })
      .then((r) => (r.ok ? r.json() : null))
      .then((json) => {
        if (json?.data) {
          setJudul(json.data.judul_masukan);
          setIsi(json.data.isi_masukan);
        }
      });
  }, [id]);

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setSaving(true);
    setError(null);
    try {
      const r = await fetch(`${API}/api/masukan/${id}/tindak-lanjut`, {
        method: "POST",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
        body: JSON.stringify({
          tanggal_tindak_lanjut: tanggal,
          deskripsi_tindak_lanjut: deskripsi,
          hasil_tindak_lanjut: hasil || null,
          status,
        }),
      });
      const json = await r.json();
      if (!r.ok) throw new Error(json.message || "Gagal menyimpan tindak lanjut.");
      router.push(`/masukan/${id}`);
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
          <Link href={`/masukan/${id}`} className="mb-3 inline-block text-sm text-slate-500 hover:text-blue-600">
            ← Kembali ke Detail Masukan
          </Link>
          <h1 className="text-2xl font-bold">Tambah Tindak Lanjut</h1>
          <p className="mt-1 text-sm text-slate-500">Catat aktivitas penanganan masukan (otomatis memperbarui status Masukan & Interaksi).</p>
        </div>

        <div className="max-w-3xl rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
          {judul && (
            <div className="mb-5 rounded-lg bg-slate-50 p-4">
              <p className="text-xs text-slate-500">Masukan yang ditangani</p>
              <p className="mt-1 font-semibold">{judul}</p>
              <p className="mt-1 text-sm text-slate-600">{isi}</p>
            </div>
          )}

          {error && <div className="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{error}</div>}

          <form onSubmit={handleSubmit} className="space-y-4">
            <div>
              <label className="mb-1.5 block text-sm font-medium">Tanggal Tindak Lanjut</label>
              <input type="datetime-local" required value={tanggal} onChange={(e) => setTanggal(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
            </div>
            <div>
              <label className="mb-1.5 block text-sm font-medium">Deskripsi Tindak Lanjut</label>
              <textarea required rows={4} value={deskripsi} onChange={(e) => setDeskripsi(e.target.value)} placeholder="Langkah penanganan yang dilakukan..." className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
            </div>
            <div>
              <label className="mb-1.5 block text-sm font-medium">Hasil Tindak Lanjut</label>
              <textarea rows={3} value={hasil} onChange={(e) => setHasil(e.target.value)} placeholder="Hasil akhir penanganan..." className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
            </div>
            <div>
              <label className="mb-1.5 block text-sm font-medium">Status Tindak Lanjut</label>
              <select value={status} onChange={(e) => setStatus(e.target.value)} className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="proses">Masih Diproses</option>
                <option value="selesai">Selesai (Tutup Masukan & Interaksi)</option>
              </select>
            </div>
            <div className="flex justify-end gap-3 pt-2">
              <Link href={`/masukan/${id}`} className="rounded-lg border px-4 py-2 text-sm">Batal</Link>
              <button type="submit" disabled={saving} className="rounded-lg bg-blue-600 px-5 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">
                {saving ? "Menyimpan..." : "Simpan Tindak Lanjut"}
              </button>
            </div>
          </form>
        </div>
      </main>
    </div>
  );
}
