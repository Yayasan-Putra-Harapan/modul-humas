"use client";

import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { useParams } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { useMdmUnits } from "@/lib/use-mdm-units";
import { formatTanggalWaktu } from "@/lib/format-date";
import { CheckCircle2, XCircle, Send, Globe } from "lucide-react";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

function getXsrfToken(): string {
  if (typeof document === "undefined") return "";
  const match = document.cookie.split("; ").find((r) => r.startsWith("XSRF-TOKEN="));
  return match ? decodeURIComponent(match.substring("XSRF-TOKEN=".length)) : "";
}

type PersetujuanPub = {
  id: number;
  status_persetujuan: string;
  catatan: string | null;
  tanggal_persetujuan: string | null;
  pemberi_persetujuan?: { id: number; name: string; unit_id?: number | null } | null;
};

type PublikasiDetail = {
  id: number;
  judul_publikasi: string;
  isi_publikasi: string;
  jenis_publikasi: string;
  cakupan_unit_id: number | null;
  cakupan_boarding?: string | null;
  cakupan_unit_ids?: number[] | null;
  status_publikasi: string;
  auto_publish?: boolean;
  published_at?: string | null;
  kanal_tayang: string[] | null;
  tautan_dokumentasi: string | null;
  gambar_url?: string | null;
  created_at: string;
  pengaju?: { name: string } | null;
  persetujuan?: PersetujuanPub[];
};

const kanalPilihan = ["Website Yayasan", "Instagram", "YouTube", "Modul Wali Murid", "Media Lokal"];

export default function DetailPublikasiPage() {
  const params = useParams();
  const id = params.id as string;
  const { getUnitName } = useMdmUnits();

  const [item, setItem] = useState<PublikasiDetail | null>(null);
  const [permissions, setPermissions] = useState<string[]>([]);
  const [userId, setUserId] = useState<number | null>(null);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [catatan, setCatatan] = useState("");
  const [tautan, setTautan] = useState("");
  const [kanalTayang, setKanalTayang] = useState<string[]>([]);
  const [notice, setNotice] = useState<string | null>(null);

  const loadData = useCallback(async () => {
    setLoading(true);
    try {
      const [uRes, pRes] = await Promise.all([
        fetch(`${API}/api/user`, { credentials: "include", headers: { Accept: "application/json" } }),
        fetch(`${API}/api/publikasi/${id}`, { credentials: "include", headers: { Accept: "application/json" } }),
      ]);
      if (uRes.ok) {
        const u = await uRes.json();
        setPermissions(u.permissions ?? []);
        setUserId(u.id ?? null);
      }
      if (pRes.ok) {
        const p = await pRes.json();
        setItem(p.data);
        setTautan(p.data?.tautan_dokumentasi ?? "");
        setKanalTayang(p.data?.kanal_tayang ?? ["Website Yayasan"]);
      }
    } finally {
      setLoading(false);
    }
  }, [id]);

  useEffect(() => {
    loadData();
  }, [loadData]);

  async function callAction(endpoint: string, method: "POST" | "PUT", body?: object) {
    setBusy(true);
    setNotice(null);
    const r = await fetch(`${API}/api/publikasi/${id}/${endpoint}`, {
      method,
      credentials: "include",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "X-XSRF-TOKEN": getXsrfToken(),
      },
      body: body ? JSON.stringify(body) : undefined,
    });
    const json = await r.json();
    setNotice(json.message ?? "Berhasil diproses.");
    setBusy(false);
    loadData();
  }

  if (loading) {
    return (
      <div className="min-h-screen bg-[#f6f8fc] md:flex">
        <AppSidebar />
        <main className="flex-1 p-8 text-center text-slate-400">Memuat detail publikasi...</main>
      </div>
    );
  }

  if (!item) {
    return (
      <div className="min-h-screen bg-[#f6f8fc] md:flex">
        <AppSidebar />
        <main className="flex-1 p-8">
          <p className="font-semibold text-red-600">Publikasi tidak ditemukan atau akses ditolak.</p>
          <Link href="/publikasi" className="mt-3 inline-block text-sm text-blue-600 hover:underline">← Kembali</Link>
        </main>
      </div>
    );
  }

  const canSubmit = permissions.includes("publikasi.submit") && ["draft", "ditolak"].includes(item.status_publikasi);
  const canEdit = permissions.includes("publikasi.update") && ["draft", "ditolak"].includes(item.status_publikasi);
  const myApprovalRow = item.persetujuan?.find((p) => p.pemberi_persetujuan?.id === userId);
  const alreadyApprovedByMe = myApprovalRow?.status_persetujuan === "disetujui";
  const canApprove =
    permissions.includes("publikasi.approve") &&
    item.status_publikasi === "menunggu_persetujuan" &&
    !alreadyApprovedByMe;
  const canPublish = permissions.includes("publikasi.publish") && item.status_publikasi === "disetujui";

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex">
      <AppSidebar />

      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-6">
          <Link href="/publikasi" className="text-sm text-slate-500 hover:text-slate-800">
            ← Kembali ke Daftar Publikasi
          </Link>

          <div className="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
              <h1 className="text-2xl font-bold text-[#0b1f4b]">{item.judul_publikasi}</h1>
              <p className="mt-1 text-sm text-slate-500">
                {item.cakupan_unit_id
                  ? `${getUnitName(item.cakupan_unit_id)}${
                      item.cakupan_boarding
                        ? ` (${item.cakupan_boarding === "smp" ? "Boarding SMP" : item.cakupan_boarding === "sma" ? "Boarding SMA" : "Boarding SMP & SMA"})`
                        : ""
                    }`
                  : item.cakupan_unit_ids && item.cakupan_unit_ids.length > 0
                    ? `Lintas Unit: ${item.cakupan_unit_ids.map((uid) => getUnitName(uid)).join(", ")}`
                    : "Seluruh Yayasan"}{" "}
                · {item.jenis_publikasi} · Pengaju: {item.pengaju?.name ?? "-"}
              </p>
            </div>
            <div className="flex flex-wrap items-center gap-2">
              <span className="rounded-full bg-slate-200 px-3 py-1 text-xs font-semibold uppercase text-slate-700">
                {item.status_publikasi.replace("_", " ")}
              </span>
              {item.auto_publish && (
                <span className="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700 border border-emerald-200">
                  Auto-Publish Web
                </span>
              )}
              {item.status_publikasi === "dipublikasikan" && (
                <Link
                  href="/publik"
                  target="_blank"
                  className="inline-flex items-center gap-1 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-700 hover:bg-emerald-100"
                >
                  <Globe className="h-3.5 w-3.5" />
                  <span>Lihat di Portal Publik</span>
                </Link>
              )}
              {canEdit && (
                <Link href={`/publikasi/${item.id}/edit`} className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-medium hover:bg-slate-50">
                  Edit Draf
                </Link>
              )}
              {canSubmit && (
                <button disabled={busy} onClick={() => callAction("submit", "POST")} className="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-700">
                  <Send className="h-3.5 w-3.5" />
                  <span>Ajukan Persetujuan</span>
                </button>
              )}
            </div>
          </div>
        </div>

        {notice && <div className="mb-5 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800">{notice}</div>}

        <div className="max-w-4xl space-y-6">
          <section className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
            <h2 className="text-base font-semibold">Naskah & Kanal Publikasi</h2>
            {item.gambar_url && (
              <div className="overflow-hidden rounded-lg border border-slate-200 bg-slate-50">
                <img src={item.gambar_url} alt={item.judul_publikasi} className="max-h-80 w-full object-cover" />
              </div>
            )}
            <p className="whitespace-pre-line text-sm leading-6 text-slate-700">{item.isi_publikasi}</p>
            <div className="grid grid-cols-1 gap-4 border-t border-slate-100 pt-4 sm:grid-cols-2 text-sm">
              <div>
                <p className="text-slate-500">Kanal Tayang</p>
                <p className="mt-1 font-medium">{item.kanal_tayang?.length ? item.kanal_tayang.join(", ") : "-"}</p>
              </div>
              <div>
                <p className="text-slate-500">Tautan Dokumentasi</p>
                {item.tautan_dokumentasi ? (
                  <a href={item.tautan_dokumentasi} target="_blank" rel="noreferrer" className="mt-1 inline-block text-blue-600 hover:underline break-all">
                    {item.tautan_dokumentasi}
                  </a>
                ) : (
                  <p className="mt-1">-</p>
                )}
              </div>
            </div>
          </section>

          {alreadyApprovedByMe && item.status_publikasi === "menunggu_persetujuan" && (
            <div className="rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800">
              Anda sudah menyetujui publikasi ini. Menunggu persetujuan Kepala Sekolah lainnya (SMP &amp; SMA untuk unit Boarding School).
            </div>
          )}

          {canApprove && (
            <section className="rounded-xl border border-amber-200 bg-white p-6 shadow-sm space-y-3">
              <h2 className="text-base font-semibold text-slate-900">Keputusan Persetujuan Pimpinan</h2>
              <textarea value={catatan} onChange={(e) => setCatatan(e.target.value)} placeholder="Catatan persetujuan / alasan penolakan (wajib jika menolak)..." rows={2} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
              <div className="flex flex-wrap gap-2">
                <button disabled={busy} onClick={() => callAction("setujui", "PUT", { catatan: catatan || undefined })} className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700">
                  <CheckCircle2 className="h-4 w-4" />
                  <span>Setujui Publikasi</span>
                </button>
                <button disabled={busy || !catatan.trim()} onClick={() => callAction("tolak", "PUT", { catatan })} className="inline-flex items-center gap-1.5 rounded-lg bg-red-600 px-4 py-2 text-xs font-semibold text-white hover:bg-red-700 disabled:opacity-50">
                  <XCircle className="h-4 w-4" />
                  <span>Tolak Publikasi</span>
                </button>
              </div>
            </section>
          )}

          {canPublish && (
            <section className="rounded-xl border border-emerald-200 bg-white p-6 shadow-sm space-y-4">
              <div className="flex items-center gap-2 text-emerald-700">
                <Globe className="h-5 w-5" />
                <h2 className="text-base font-semibold">Terbitkan Publikasi Resmi</h2>
              </div>
              <div className="flex flex-wrap gap-2">
                {kanalPilihan.map((k) => (
                  <label key={k} className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-1.5 text-xs cursor-pointer">
                    <input
                      type="checkbox"
                      checked={kanalTayang.includes(k)}
                      onChange={() => setKanalTayang((prev) => (prev.includes(k) ? prev.filter((x) => x !== k) : [...prev, k]))}
                    />
                    <span>{k}</span>
                  </label>
                ))}
              </div>
              <input value={tautan} onChange={(e) => setTautan(e.target.value)} placeholder="Tautan postingan resmi (https://...)" className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
              <button disabled={busy} onClick={() => callAction("publish", "PUT", { kanal_tayang: kanalTayang, tautan_dokumentasi: tautan || undefined })} className="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700">
                Tandai Sudah Dipublikasikan
              </button>
            </section>
          )}

          {item.persetujuan && item.persetujuan.length > 0 && (
            <section className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm space-y-2">
              <h2 className="text-base font-semibold">Daftar &amp; Riwayat Persetujuan Pimpinan</h2>
              {item.persetujuan.map((pr) => (
                <div key={pr.id} className="rounded-lg border border-slate-100 bg-slate-50 p-3 text-sm flex items-center justify-between gap-2">
                  <div>
                    <p className="font-medium">
                      {pr.pemberi_persetujuan?.name ?? "Pimpinan"}
                      {pr.pemberi_persetujuan?.unit_id
                        ? ` (${getUnitName(pr.pemberi_persetujuan.unit_id)})`
                        : ""}{" "}
                      —{" "}
                      <span
                        className={`capitalize font-semibold ${
                          pr.status_persetujuan === "disetujui"
                            ? "text-emerald-700"
                            : pr.status_persetujuan === "ditolak"
                              ? "text-red-700"
                              : "text-amber-700"
                        }`}
                      >
                        {pr.status_persetujuan}
                      </span>
                    </p>
                    {pr.catatan && <p className="text-xs text-slate-600">Catatan: {pr.catatan}</p>}
                  </div>
                  <span className="text-xs text-slate-400">
                    {pr.tanggal_persetujuan ? formatTanggalWaktu(pr.tanggal_persetujuan) : "Menunggu"}
                  </span>
                </div>
              ))}
            </section>
          )}
        </div>
      </main>
    </div>
  );
}
