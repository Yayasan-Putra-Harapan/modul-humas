"use client";

import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { useParams } from "next/navigation";
import { useEffect, useState } from "react";
import { formatTanggalWaktu } from "@/lib/format-date";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

type TindakLanjut = {
  id: number;
  tanggal_tindak_lanjut: string;
  deskripsi_tindak_lanjut: string;
  hasil_tindak_lanjut: string | null;
  status: string;
};

type MasukanItem = {
  id: number;
  judul_masukan: string;
  isi_masukan: string;
  jenis_masukan: string;
  status_masukan: string;
  tindak_lanjut?: TindakLanjut[];
};

export default function TindakLanjutPage() {
  const params = useParams();
  const id = params.id as string;
  const [item, setItem] = useState<MasukanItem | null>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    fetch(`${API}/api/masukan/${id}`, {
      credentials: "include",
      headers: { Accept: "application/json" },
    })
      .then((r) => (r.ok ? r.json() : null))
      .then((json) => setItem(json?.data ?? null))
      .finally(() => setLoading(false));
  }, [id]);

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex">
      <AppSidebar />
      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-6">
          <Link href={`/masukan/${id}`} className="mb-3 inline-block text-sm text-slate-500 hover:text-blue-600">
            ← Kembali ke Detail Masukan
          </Link>
          <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
              <h1 className="text-2xl font-bold">Riwayat Tindak Lanjut</h1>
              <p className="mt-1 text-sm text-slate-500">Daftar aktivitas penanganan masukan stakeholder.</p>
            </div>
            <Link href={`/masukan/${id}/tindak-lanjut/tambah`} className="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">
              + Tambah Tindak Lanjut
            </Link>
          </div>
        </div>

        {loading ? (
          <div className="rounded-xl border bg-white p-8 text-center text-slate-400">Memuat riwayat...</div>
        ) : !item ? (
          <div className="rounded-xl border bg-white p-8 text-red-600">Masukan tidak ditemukan.</div>
        ) : (
          <div className="space-y-6">
            <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
              <p className="text-xs text-slate-500">Masukan yang ditangani</p>
              <h2 className="mt-1 text-lg font-semibold">{item.judul_masukan}</h2>
              <p className="mt-1 text-sm text-slate-600">{item.isi_masukan}</p>
            </div>
            <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm space-y-3">
              {(item.tindak_lanjut ?? []).length === 0 ? (
                <p className="text-sm text-slate-400">Belum ada catatan tindak lanjut.</p>
              ) : (
                item.tindak_lanjut!.map((tl) => (
                  <div key={tl.id} className="rounded-lg border border-slate-100 bg-slate-50 p-4 text-sm">
                    <div className="flex items-center justify-between">
                      <span className="text-xs text-slate-500">{formatTanggalWaktu(tl.tanggal_tindak_lanjut)}</span>
                      <span className="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold capitalize text-emerald-700">{tl.status}</span>
                    </div>
                    <p className="mt-1 font-medium">{tl.deskripsi_tindak_lanjut}</p>
                    {tl.hasil_tindak_lanjut && <p className="mt-1 text-xs text-slate-600">Hasil: {tl.hasil_tindak_lanjut}</p>}
                  </div>
                ))
              )}
            </div>
          </div>
        )}
      </main>
    </div>
  );
}
