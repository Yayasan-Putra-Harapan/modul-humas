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

export default function EditSurveiPage() {
  const params = useParams();
  const router = useRouter();
  const id = params.id as string;

  const [judul, setJudul] = useState("");
  const [deskripsi, setDeskripsi] = useState("");
  const [status, setStatus] = useState("aktif");
  const [tanggalMulai, setTanggalMulai] = useState("");
  const [tanggalSelesai, setTanggalSelesai] = useState("");
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    fetch(`${API}/api/survei/${id}`, {
      credentials: "include",
      headers: { Accept: "application/json" },
    })
      .then((r) => (r.ok ? r.json() : null))
      .then((json) => {
        const d = json?.data;
        if (d) {
          setJudul(d.judul ?? "");
          setDeskripsi(d.deskripsi ?? "");
          setStatus(d.status ?? "aktif");
          setTanggalMulai(d.tanggal_mulai?.slice(0, 10) ?? "");
          setTanggalSelesai(d.tanggal_selesai?.slice(0, 10) ?? "");
        }
      })
      .finally(() => setLoading(false));
  }, [id]);

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setSaving(true);
    await fetch(`${API}/api/survei/${id}`, {
      method: "PUT",
      credentials: "include",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "X-XSRF-TOKEN": getXsrfToken(),
      },
      body: JSON.stringify({
        judul,
        deskripsi: deskripsi || null,
        status,
        tanggal_mulai: tanggalMulai || null,
        tanggal_selesai: tanggalSelesai || null,
      }),
    });
    setSaving(false);
    router.push(`/survei/${id}`);
  }

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex">
      <AppSidebar />
      <main className="min-w-0 flex-1 p-6 md:p-8">
        <Link href={`/survei/${id}`} className="text-sm text-slate-500 hover:text-slate-800">← Kembali</Link>
        <h1 className="mt-3 mb-6 text-2xl font-bold">Edit Survei</h1>
        {loading ? (
          <div className="rounded-xl border bg-white p-8 text-center text-slate-400">Memuat data...</div>
        ) : (
          <form onSubmit={handleSubmit} className="max-w-3xl space-y-4 rounded-xl border bg-white p-6 shadow-sm">
            <div>
              <label className="mb-1 block text-sm font-medium">Judul Survei</label>
              <input required value={judul} onChange={(e) => setJudul(e.target.value)} className="w-full rounded-lg border px-3 py-2 text-sm" />
            </div>
            <div>
              <label className="mb-1 block text-sm font-medium">Deskripsi</label>
              <textarea rows={3} value={deskripsi} onChange={(e) => setDeskripsi(e.target.value)} className="w-full rounded-lg border px-3 py-2 text-sm" />
            </div>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
              <div>
                <label className="mb-1 block text-sm font-medium">Status</label>
                <select value={status} onChange={(e) => setStatus(e.target.value)} className="w-full rounded-lg border px-3 py-2 text-sm">
                  <option value="aktif">Aktif</option>
                  <option value="draft">Draft</option>
                  <option value="ditutup">Ditutup</option>
                </select>
              </div>
              <div>
                <label className="mb-1 block text-sm font-medium">Tanggal Mulai</label>
                <input type="date" value={tanggalMulai} onChange={(e) => setTanggalMulai(e.target.value)} className="w-full rounded-lg border px-3 py-2 text-sm" />
              </div>
              <div>
                <label className="mb-1 block text-sm font-medium">Tanggal Selesai</label>
                <input type="date" value={tanggalSelesai} onChange={(e) => setTanggalSelesai(e.target.value)} className="w-full rounded-lg border px-3 py-2 text-sm" />
              </div>
            </div>
            <div className="flex justify-end gap-3 pt-2">
              <Link href={`/survei/${id}`} className="rounded-lg border px-4 py-2 text-sm">Batal</Link>
              <button type="submit" disabled={saving} className="rounded-lg bg-blue-600 px-5 py-2 text-sm font-medium text-white">
                {saving ? "Menyimpan..." : "Simpan"}
              </button>
            </div>
          </form>
        )}
      </main>
    </div>
  );
}
