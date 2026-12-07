"use client";

import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { useParams } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { useMdmUnits } from "@/lib/use-mdm-units";
import { formatTanggalWaktu } from "@/lib/format-date";

const getApiBase = () => {
  if (process.env.NEXT_PUBLIC_API_URL) return process.env.NEXT_PUBLIC_API_URL;
  if (typeof window !== "undefined" && window.location.hostname === "127.0.0.1") {
    return "http://127.0.0.1:8000";
  }
  return "http://localhost:8000";
};

function getXsrfToken(): string {
  if (typeof document === "undefined") return "";
  const match = document.cookie.split("; ").find((r) => r.startsWith("XSRF-TOKEN="));
  return match ? decodeURIComponent(match.substring("XSRF-TOKEN=".length)) : "";
}

type TindakLanjut = {
  id: number;
  tanggal_tindak_lanjut: string;
  deskripsi_tindak_lanjut: string;
  hasil_tindak_lanjut: string | null;
  status: string;
};

type MasukanDetail = {
  id: number;
  tiket_wali_murid_id: string | null;
  jenis_masukan: string;
  judul_masukan: string;
  isi_masukan: string;
  sumber_masukan: string;
  nama_pengirim: string | null;
  kontak_pengirim: string | null;
  prioritas: string;
  status_masukan: string;
  arahan_pimpinan: string | null;
  created_at: string;
  pemberi_arahan?: { name: string; role: string } | null;
  interaksi?: { id: number; unit_id: number | null; status: string } | null;
  tindak_lanjut?: TindakLanjut[];
  chat_sessions_count?: number;
  chat_sessions?: Array<{
    id: number;
    kode_sesi: string;
    nama_pengirim: string;
    topik: string;
    kategori: string | null;
    status: string;
  }>;
};

export default function DetailMasukanPage() {
  const params = useParams();
  const id = params.id as string;
  const { getUnitName } = useMdmUnits();

  const [item, setItem] = useState<MasukanDetail | null>(null);
  const [permissions, setPermissions] = useState<string[]>([]);
  const [loading, setLoading] = useState(true);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);
  const [arahan, setArahan] = useState("");
  const [showArahanForm, setShowArahanForm] = useState(false);
  const [saving, setSaving] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);

  const loadData = useCallback(async () => {
    setLoading(true);
    setErrorMsg(null);
    const api = getApiBase();
    try {
      const [uRes, mRes] = await Promise.all([
        fetch(`${api}/api/user`, { credentials: "include", headers: { Accept: "application/json" } }),
        fetch(`${api}/api/masukan/${id}`, { credentials: "include", headers: { Accept: "application/json" } }),
      ]);
      if (uRes.ok) {
        const u = await uRes.json();
        setPermissions(u.permissions ?? []);
      }
      if (mRes.ok) {
        const m = await mRes.json();
        setItem(m.data);
        setArahan(m.data?.arahan_pimpinan ?? "");
      } else {
        setItem(null);
        const errJson = await mRes.json().catch(() => null);
        if (mRes.status === 401) {
          setErrorMsg("Sesi login Anda tidak aktif atau sudah berakhir. Silakan login kembali.");
        } else if (mRes.status === 403) {
          setErrorMsg(errJson?.message ?? "Anda tidak memiliki hak akses untuk melihat masukan ini.");
        } else if (mRes.status === 404) {
          setErrorMsg(`Data masukan #${id} tidak ditemukan (mungkin sudah dihapus).`);
        } else {
          setErrorMsg(errJson?.message ?? "Gagal memuat detail masukan.");
        }
      }
    } catch {
      setErrorMsg("Tidak dapat terhubung ke server backend.");
    } finally {
      setLoading(false);
    }
  }, [id]);

  useEffect(() => {
    loadData();
  }, [loadData]);

  async function handleSimpanArahan() {
    if (!arahan.trim()) return;
    setSaving(true);
    setNotice(null);
    try {
      const r = await fetch(`${getApiBase()}/api/masukan/${id}/arahan`, {
        method: "PUT",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
        body: JSON.stringify({ arahan_pimpinan: arahan }),
      });
      const json = await r.json();
      if (r.ok) {
        setShowArahanForm(false);
        setNotice("Arahan pimpinan berhasil disimpan dan notifikasi dikirim ke Humas.");
        loadData();
      } else {
        setNotice(json.message || "Gagal menyimpan arahan.");
      }
    } finally {
      setSaving(false);
    }
  }

  if (loading) {
    return (
      <div className="min-h-screen bg-[#f6f8fc] md:flex">
        <AppSidebar />
        <main className="flex-1 p-8 text-center text-slate-400">Memuat detail masukan...</main>
      </div>
    );
  }

  if (!item) {
    return (
      <div className="min-h-screen bg-[#f6f8fc] md:flex">
        <AppSidebar />
        <main className="flex-1 p-8">
          <p className="font-semibold text-red-600">
            {errorMsg ?? "Data masukan tidak ditemukan atau akses ditolak."}
          </p>
          <Link href="/masukan" className="mt-3 inline-block text-sm text-blue-600 hover:underline">← Kembali</Link>
        </main>
      </div>
    );
  }

  const canGiveDirection = permissions.includes("masukan.give_direction");
  const canFollowUp = permissions.includes("masukan.follow_up");

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex">
      <AppSidebar />

      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-6">
          <Link href="/masukan" className="mb-3 inline-block text-sm text-slate-500 hover:text-blue-600">
            ← Kembali ke Daftar Masukan
          </Link>

          <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
              <h1 className="text-2xl font-bold text-[#0b1f4b]">{item.judul_masukan}</h1>
              <p className="mt-1 text-sm text-slate-500">
                {getUnitName(item.interaksi?.unit_id)} · {formatTanggalWaktu(item.created_at)}
              </p>
            </div>
            <div className="flex flex-wrap gap-2">
              {item.interaksi && (
                <Link
                  href={`/interaksi/${item.interaksi.id}`}
                  className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-medium hover:bg-slate-50"
                >
                  Lihat Interaksi Induk
                </Link>
              )}
              {canFollowUp && (
                <Link
                  href={`/masukan/${item.id}/tindak-lanjut/tambah`}
                  className="rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-700"
                >
                  + Catat Tindak Lanjut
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

        <div className="mb-6 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
          <div className="mb-4 flex items-center justify-between">
            <h2 className="font-semibold text-slate-900">Informasi Masukan</h2>
            <span className="rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold capitalize text-amber-700 border border-amber-200">
              {item.status_masukan}
            </span>
          </div>

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 text-sm">
            <div>
              <p className="text-slate-500">Pengirim</p>
              <p className="mt-1 font-medium">{item.nama_pengirim ?? "-"} {item.kontak_pengirim ? `(${item.kontak_pengirim})` : ""}</p>
            </div>
            <div>
              <p className="text-slate-500">Sumber & Jenis</p>
              <p className="mt-1 font-medium">{item.sumber_masukan} · {item.jenis_masukan}</p>
            </div>
            <div>
              <p className="text-slate-500">Prioritas</p>
              <p className="mt-1 font-medium capitalize">{item.prioritas}</p>
            </div>
            <div>
              <p className="text-slate-500">Kode Tiket Wali Murid</p>
              <p className="mt-1 font-mono text-xs">{item.tiket_wali_murid_id ?? "-"}</p>
            </div>
          </div>

          <div className="mt-5 border-t border-slate-100 pt-4 text-sm">
            <p className="text-slate-500">Isi Masukan</p>
            <p className="mt-1 leading-6 text-slate-800">{item.isi_masukan}</p>
          </div>
        </div>

        {/* Arahan Pimpinan */}
        <div className="mb-6 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
          <div className="mb-3 flex items-center justify-between">
            <h2 className="font-semibold text-slate-900">Arahan Pimpinan</h2>
            {canGiveDirection && (
              <button
                onClick={() => setShowArahanForm(!showArahanForm)}
                className="rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-100"
              >
                {item.arahan_pimpinan ? "Perbarui Arahan" : "+ Berikan Arahan"}
              </button>
            )}
          </div>

          {item.arahan_pimpinan ? (
            <div className="rounded-lg bg-blue-50 p-4 text-sm border border-blue-100">
              <p className="text-xs font-semibold text-blue-900 mb-1">
                Dari: {item.pemberi_arahan?.name ?? "Pimpinan"}
              </p>
              <p className="text-blue-800">{item.arahan_pimpinan}</p>
            </div>
          ) : (
            <p className="text-sm text-slate-400">Belum ada arahan dari Kepala Sekolah atau Ketua Yayasan.</p>
          )}

          {showArahanForm && (
            <div className="mt-4 space-y-3 border-t border-slate-100 pt-4">
              <textarea
                rows={3}
                value={arahan}
                onChange={(e) => setArahan(e.target.value)}
                placeholder="Tuliskan arahan tindak lanjut untuk tim Humas..."
                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
              />
              <div className="flex justify-end gap-2">
                <button type="button" onClick={() => setShowArahanForm(false)} className="rounded-lg border px-3 py-1.5 text-xs">Batal</button>
                <button type="button" disabled={saving} onClick={handleSimpanArahan} className="rounded-lg bg-blue-600 px-4 py-1.5 text-xs font-semibold text-white">
                  {saving ? "Menyimpan..." : "Simpan Arahan"}
                </button>
              </div>
            </div>
          )}
        </div>

        {/* Riwayat Tindak Lanjut */}
        <div className="mb-6 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
          <div className="mb-4 flex items-center justify-between">
            <h2 className="font-semibold text-slate-900">Riwayat Tindak Lanjut</h2>
            <Link href={`/masukan/${item.id}/tindak-lanjut`} className="text-xs font-medium text-blue-600 hover:underline">
              Lihat Semua →
            </Link>
          </div>
          {!item.tindak_lanjut || item.tindak_lanjut.length === 0 ? (
            <p className="text-sm text-slate-400">Belum ada catatan tindak lanjut.</p>
          ) : (
            <div className="space-y-3">
              {item.tindak_lanjut.map((tl) => (
                <div key={tl.id} className="rounded-lg border border-slate-100 bg-slate-50 p-4 text-sm">
                  <div className="flex items-center justify-between">
                    <span className="text-xs text-slate-500">{formatTanggalWaktu(tl.tanggal_tindak_lanjut)}</span>
                    <span className="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold capitalize text-emerald-700">{tl.status}</span>
                  </div>
                  <p className="mt-1.5 font-medium text-slate-800">{tl.deskripsi_tindak_lanjut}</p>
                  {tl.hasil_tindak_lanjut && <p className="mt-1 text-xs text-slate-600">Hasil: {tl.hasil_tindak_lanjut}</p>}
                </div>
              ))}
            </div>
          )}
        </div>

        {/* Percakapan / Tiket Terkait (Banyak Chat -> 1 Masukan) */}
        {item.chat_sessions && item.chat_sessions.length > 0 && (
          <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
              <div>
                <h2 className="font-semibold text-[#0b1f4b]">
                  Percakapan &amp; Tiket Wali Murid Terkait ({item.chat_sessions.length})
                </h2>
                <p className="text-xs text-slate-500">
                  Arahan pimpinan dan tindak lanjut pada masukan ini otomatis dikirim ke semua percakapan terkait.
                </p>
              </div>
              <Link href="/live-chat" className="text-xs font-medium text-[#1d5fd6] hover:underline">
                Buka Live Chat →
              </Link>
            </div>
            <div className="space-y-2">
              {item.chat_sessions.map((cs) => (
                <div
                  key={cs.id}
                  className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-100 bg-[#f6f8fc] px-4 py-2.5 text-sm"
                >
                  <div>
                    <p className="font-medium text-[#0b1f4b]">
                      {cs.nama_pengirim} · <span className="font-mono text-xs text-slate-500">{cs.kode_sesi}</span>
                    </p>
                    <p className="text-xs text-slate-600">
                      {cs.kategori ? `[${cs.kategori.toUpperCase()}] ` : ""}
                      {cs.topik}
                    </p>
                  </div>
                  <span className="rounded-full bg-white px-2.5 py-0.5 text-xs font-semibold capitalize text-[#0b1f4b] border border-slate-200">
                    {cs.status}
                  </span>
                </div>
              ))}
            </div>
          </div>
        )}
      </main>
    </div>
  );
}
