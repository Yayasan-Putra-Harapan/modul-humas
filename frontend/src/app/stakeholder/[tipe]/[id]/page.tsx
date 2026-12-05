"use client";

import { useEffect, useState } from "react";
import { useParams, useRouter } from "next/navigation";
import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { ArrowLeft, MessagesSquare, MessageCircle, Inbox, Database } from "lucide-react";
import { formatTanggalWaktu } from "@/lib/format-date";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

type Stakeholder = {
  id: number;
  tipe: string;
  label: string;
  nama: string;
  email: string | null;
  telepon: string | null;
  unit_id: number | null;
  unit_ids: number[];
  detail: Record<string, unknown>;
};

type TimelineInteraksi = {
  id: number;
  tanggal_interaksi: string;
  jenis_interaksi: string;
  topik_interaksi: string;
  sumber_interaksi: string;
  masukan?: {
    id: number;
    judul_masukan: string;
    status_masukan: string;
  } | null;
};

type TimelineChat = {
  id: number;
  kode_sesi: string;
  topik: string;
  status: string;
  last_message_at: string | null;
};

export default function StakeholderDetailPage() {
  const params = useParams();
  const router = useRouter();
  const tipe = params.tipe as string;
  const id = params.id as string;

  const [data, setData] = useState<Stakeholder | null>(null);
  const [timeline, setTimeline] = useState<{ interaksi: TimelineInteraksi[]; chat: TimelineChat[] }>({
    interaksi: [],
    chat: [],
  });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    fetch(`${API}/api/stakeholder/${tipe}/${id}`, {
      credentials: "include",
      headers: { Accept: "application/json" },
    })
      .then(async (r) => {
        if (r.status === 404) { setError("Stakeholder tidak ditemukan."); return; }
        if (r.status === 403) { setError("Anda tidak memiliki akses ke data ini."); return; }
        if (!r.ok) { setError("Gagal memuat data."); return; }
        const json = await r.json();
        setData(json.data);
        setTimeline(json.timeline ?? { interaksi: [], chat: [] });
      })
      .catch(() => setError("Tidak dapat menghubungi server."))
      .finally(() => setLoading(false));
  }, [tipe, id]);

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex">
      <AppSidebar />
      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-6 flex items-center gap-3">
          <button onClick={() => router.back()} className="inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800">
            <ArrowLeft className="h-4 w-4" strokeWidth={1.75} />
            <span>Kembali</span>
          </button>
          <span className="text-slate-300">/</span>
          <h1 className="text-xl font-bold">Profil 360° Stakeholder</h1>
        </div>

        {loading && (
          <div className="rounded-xl border bg-white p-8 text-center text-slate-400">Memuat data...</div>
        )}

        {error && (
          <div className="rounded-xl border border-red-200 bg-red-50 p-6 text-center text-red-700">{error}</div>
        )}

        {data && (
          <div className="space-y-5">
            {/* Info utama */}
            <div className="rounded-xl border bg-white p-6 shadow-sm">
              <div className="mb-4 flex items-center justify-between">
                <h2 className="text-lg font-semibold">{data.nama}</h2>
                <span className={`rounded-full px-3 py-1 text-xs font-medium ${
                  data.tipe === "orang_tua"
                    ? "bg-blue-100 text-blue-700"
                    : "bg-green-100 text-green-700"
                }`}>
                  {data.label}
                </span>
              </div>
              <div className="grid gap-3 text-sm sm:grid-cols-2">
                <div>
                  <span className="text-slate-500">Email</span>
                  <p className="font-medium">{data.email ?? "-"}</p>
                </div>
                <div>
                  <span className="text-slate-500">Telepon</span>
                  <p className="font-medium">{data.telepon ?? "-"}</p>
                </div>
              </div>
            </div>

            {/* Timeline 360° CRM */}
            <div className="rounded-xl border bg-white p-6 shadow-sm">
              <h3 className="mb-4 text-base font-semibold">Riwayat Hubungan CRM (360°)</h3>
              {timeline.interaksi.length === 0 && timeline.chat.length === 0 ? (
                <p className="text-sm text-slate-400">
                  Belum ada riwayat interaksi, masukan, atau live chat yang terhubung dengan stakeholder ini.
                </p>
              ) : (
                <div className="space-y-3">
                  {timeline.interaksi.map((item) => (
                    <div key={`int-${item.id}`} className="flex items-start justify-between gap-3 rounded-lg border border-slate-100 bg-slate-50 p-3.5 text-sm">
                      <div className="flex items-start gap-2.5">
                        <MessagesSquare className="mt-0.5 h-4 w-4 shrink-0 text-blue-600" strokeWidth={1.75} />
                        <div>
                          <Link href={`/interaksi/${item.id}`} className="font-semibold text-slate-800 hover:underline">
                            {item.topik_interaksi}
                          </Link>
                          <p className="text-xs text-slate-500">
                            {item.jenis_interaksi} · {item.sumber_interaksi}
                          </p>
                          {item.masukan && (
                            <Link
                              href={`/masukan/${item.masukan.id}`}
                              className="mt-1.5 inline-flex items-center gap-1 rounded bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800"
                            >
                              <Inbox className="h-3 w-3" />
                              <span>Masukan: {item.masukan.status_masukan}</span>
                            </Link>
                          )}
                        </div>
                      </div>
                      <span className="text-xs text-slate-400">{formatTanggalWaktu(item.tanggal_interaksi)}</span>
                    </div>
                  ))}
                  {timeline.chat.map((c) => (
                    <div key={`chat-${c.id}`} className="flex items-start justify-between gap-3 rounded-lg border border-slate-100 bg-slate-50 p-3.5 text-sm">
                      <div className="flex items-start gap-2.5">
                        <MessageCircle className="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" strokeWidth={1.75} />
                        <div>
                          <Link href="/live-chat" className="font-semibold text-slate-800 hover:underline">
                            Live Chat: {c.topik}
                          </Link>
                          <p className="text-xs text-slate-500">
                            {c.kode_sesi} · Status: {c.status}
                          </p>
                        </div>
                      </div>
                      <span className="text-xs text-slate-400">{formatTanggalWaktu(c.last_message_at)}</span>
                    </div>
                  ))}
                </div>
              )}
            </div>

            {/* Data mentah dari MDM */}
            <div className="rounded-xl border bg-white p-6 shadow-sm">
              <div className="mb-3 flex items-center gap-2">
                <Database className="h-4 w-4 text-slate-500" strokeWidth={1.75} />
                <h3 className="font-semibold">Data Induk dari Modul Master Data</h3>
              </div>
              <pre className="overflow-auto rounded-lg bg-slate-50 p-4 text-xs text-slate-700">
                {JSON.stringify(data.detail, null, 2)}
              </pre>
              <p className="mt-3 text-xs text-slate-400">
                Data ini bersifat Read-Only dan hanya dapat diubah melalui Modul Master Data.
              </p>
            </div>
          </div>
        )}
      </main>
    </div>
  );
}
