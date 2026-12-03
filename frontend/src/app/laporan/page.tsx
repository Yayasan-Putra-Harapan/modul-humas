"use client";

import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { useEffect, useState } from "react";
import { Download, ArrowRight } from "lucide-react";
import { useMdmUnits } from "@/lib/use-mdm-units";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

type User = {
  name: string;
  role: string;
  unit_id: number | null;
  is_yayasan_scope: boolean;
  permissions: string[];
};

type Ringkasan = {
  interaksi: number;
  masukan: number;
  kegiatan: number;
  publikasi: number;
  survei: number;
  survei_respon?: number;
  rata_rata_survei?: number | null;
};

const laporanKategori = [
  {
    id: "interaksi",
    href: "/interaksi",
    title: "Rekapitulasi Interaksi Stakeholder",
    desc: "Laporan rekap interaksi, media komunikasi, dan distribusi topik.",
    unit: "Catatan",
  },
  {
    id: "masukan",
    href: "/masukan",
    title: "Rekapitulasi Masukan & Tindak Lanjut",
    desc: "Laporan status penanganan masukan, keluhan, dan tindak lanjut.",
    unit: "Masukan",
  },
  {
    id: "kegiatan",
    href: "/perencanaan-kegiatan",
    title: "Rekapitulasi Perencanaan & Realisasi Kegiatan",
    desc: "Laporan pelaksanaan program kerja Humas dan evaluasi kegiatan.",
    unit: "Program",
  },
  {
    id: "publikasi",
    href: "/publikasi",
    title: "Rekapitulasi Publikasi & Dokumentasi",
    desc: "Laporan materi publikasi, status persetujuan, dan media publikasi.",
    unit: "Konten",
  },
  {
    id: "survei",
    href: "/survei",
    title: "Rekapitulasi Hasil Survei Kepuasan",
    desc: "Laporan penilaian stakeholder atas layanan dan citra yayasan.",
    unit: "Survei",
  },
] as const;

export default function LaporanPage() {
  const { getUnitName } = useMdmUnits();
  const [user, setUser] = useState<User | null>(null);
  const [ringkasan, setRingkasan] = useState<Ringkasan | null>(null);

  useEffect(() => {
    fetch(`${API}/api/user`, {
      credentials: "include",
      headers: { Accept: "application/json" },
    })
      .then((res) => (res.ok ? res.json() : null))
      .then((data) => {
        if (data) setUser(data);
      })
      .catch(() => {});

    fetch(`${API}/api/laporan/ringkasan`, {
      credentials: "include",
      headers: { Accept: "application/json" },
    })
      .then((res) => (res.ok ? res.json() : null))
      .then((json) => {
        if (json?.data) setRingkasan(json.data);
      })
      .catch(() => {});
  }, []);

  const canExport = user?.permissions?.includes("laporan.export");

  const handleExport = (kategori: string) => {
    window.open(
      `${API}/api/laporan/export?kategori=${encodeURIComponent(kategori)}`,
      "_blank"
    );
  };

  return (
    <div className="min-h-screen bg-slate-50 text-slate-800 md:flex">
      <AppSidebar />

      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-8 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h1 className="text-2xl font-bold text-slate-900">
              Laporan & Rekapitulasi Humas
            </h1>
            <p className="mt-1 text-sm text-slate-500">
              {user?.is_yayasan_scope
                ? "Rekapitulasi seluruh aktivitas Humas pada tingkat Yayasan dan seluruh unit."
                : `Rekapitulasi data dan aktivitas Humas khusus ${getUnitName(user?.unit_id, "Unit Anda")}.`}
            </p>
          </div>

          <span
            className={`w-fit rounded-lg px-3 py-1.5 text-xs font-semibold ${
              user?.is_yayasan_scope
                ? "bg-indigo-100 text-indigo-700"
                : "bg-emerald-100 text-emerald-700"
            }`}
          >
            {user?.is_yayasan_scope ? "Cakupan: Seluruh Yayasan" : `Cakupan: ${getUnitName(user?.unit_id, "Unit")}`}
          </span>
        </div>

        {/* Daftar Modul Laporan */}
        <div className="grid gap-5 md:grid-cols-2">
          {laporanKategori.map((item) => {
            const countVal = ringkasan ? ringkasan[item.id] : 0;
            return (
              <div
                key={item.id}
                className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm transition hover:shadow-md"
              >
                <div className="flex items-start justify-between">
                  <div>
                    <h2 className="text-base font-semibold text-slate-900">
                      {item.title}
                    </h2>
                    <p className="mt-1.5 text-xs text-slate-500 leading-relaxed">
                      {item.desc}
                    </p>
                  </div>
                  <span className="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600">
                    {countVal} {item.unit}
                    {item.id === "survei" && ringkasan?.survei_respon !== undefined
                      ? ` · ${ringkasan.survei_respon} respon${
                          ringkasan.rata_rata_survei !== null && ringkasan.rata_rata_survei !== undefined
                            ? ` (${ringkasan.rata_rata_survei}/5)`
                            : ""
                        }`
                      : ""}
                  </span>
                </div>

                <div className="mt-6 flex items-center justify-between border-t border-slate-100 pt-4">
                  <Link
                    href={item.href}
                    className="inline-flex items-center gap-1 text-xs font-semibold text-blue-600 hover:underline"
                  >
                    <span>Lihat Rekapitulasi</span>
                    <ArrowRight className="h-3.5 w-3.5" strokeWidth={1.75} />
                  </Link>

                  {canExport ? (
                    <button
                      onClick={() => handleExport(item.id)}
                      className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                      <Download className="h-3.5 w-3.5" strokeWidth={1.75} />
                      <span>Ekspor CSV / Excel</span>
                    </button>
                  ) : (
                    <span className="text-[11px] text-slate-400 italic">
                      Ekspor dibatasi
                    </span>
                  )}
                </div>
              </div>
            );
          })}
        </div>
      </main>
    </div>
  );
}
