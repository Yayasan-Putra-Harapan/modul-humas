"use client";

import Image from "next/image";
import Link from "next/link";
import { useEffect, useState, useCallback } from "react";
import {
  Newspaper,
  MessageSquarePlus,
  BarChart3,
  Send,
  CheckCircle2,
  ExternalLink,
  Search,
  Star,
} from "lucide-react";
import { formatTanggalWaktu } from "@/lib/format-date";

const getApiBase = () => {
  if (process.env.NEXT_PUBLIC_API_URL) return process.env.NEXT_PUBLIC_API_URL;
  if (typeof window !== "undefined" && window.location.hostname === "127.0.0.1") {
    return "http://127.0.0.1:8000";
  }
  return "http://localhost:8000";
};

type UnitOption = {
  id: number;
  nama_unit: string;
  jenjang: string | null;
};

type PublicPublikasi = {
  id: number;
  slug: string | null;
  judul_publikasi: string;
  isi_publikasi: string;
  jenis_publikasi: string;
  cakupan_unit_id: number | null;
  kanal_tayang: string[];
  tautan_dokumentasi: string | null;
  published_at: string | null;
  penulis: string;
};

type PertanyaanSurvei = {
  id: string;
  teks: string;
  tipe: "rating" | "teks";
};

type PublicSurvei = {
  id: number;
  unit_id: number | null;
  judul: string;
  deskripsi: string | null;
  pertanyaan: PertanyaanSurvei[];
  tanggal_mulai: string | null;
  tanggal_selesai: string | null;
};

export default function PortalPublikPage() {
  const [tab, setTab] = useState<"berita" | "masukan" | "survei">("berita");
  const [units, setUnits] = useState<UnitOption[]>([]);

  // Berita
  const [publikasi, setPublikasi] = useState<PublicPublikasi[]>([]);
  const [unitFilter, setUnitFilter] = useState("");
  const [searchBerita, setSearchBerita] = useState("");
  const [selectedBerita, setSelectedBerita] = useState<PublicPublikasi | null>(null);
  const [loadingBerita, setLoadingBerita] = useState(true);

  // Form Kritik/Masukan Publik
  const [namaPengirim, setNamaPengirim] = useState("");
  const [kontakPengirim, setKontakPengirim] = useState("");
  const [unitMasukan, setUnitMasukan] = useState("");
  const [jenisMasukan, setJenisMasukan] = useState("Saran");
  const [judulMasukan, setJudulMasukan] = useState("");
  const [isiMasukan, setIsiMasukan] = useState("");
  const [masukanSubmitting, setMasukanSubmitting] = useState(false);
  const [masukanResult, setMasukanResult] = useState<{ kode: string; message: string } | null>(null);
  const [masukanError, setMasukanError] = useState<string | null>(null);

  // Survei Publik
  const [surveis, setSurveis] = useState<PublicSurvei[]>([]);
  const [activeSurvei, setActiveSurvei] = useState<PublicSurvei | null>(null);
  const [namaResponden, setNamaResponden] = useState("");
  const [peranResponden, setPeranResponden] = useState("Wali Murid");
  const [kontakResponden, setKontakResponden] = useState("");
  const [jawaban, setJawaban] = useState<Record<string, string | number>>({});
  const [surveiSubmitting, setSurveiSubmitting] = useState(false);
  const [surveiNotice, setSurveiNotice] = useState<string | null>(null);
  const [surveiError, setSurveiError] = useState<string | null>(null);

  const getUnitName = (unitId: number | null) => {
    if (!unitId) return "Yayasan Putra Harapan";
    return units.find((u) => u.id === unitId)?.nama_unit ?? `Unit #${unitId}`;
  };

  const loadBerita = useCallback(async () => {
    setLoadingBerita(true);
    try {
      const params = new URLSearchParams();
      if (unitFilter) params.set("unit_id", unitFilter);
      if (searchBerita) params.set("q", searchBerita);
      const r = await fetch(`${getApiBase()}/api/public/publikasi?${params}`, {
        headers: { Accept: "application/json" },
      });
      if (r.ok) {
        const json = await r.json();
        setPublikasi(json.data?.data ?? []);
      }
    } finally {
      setLoadingBerita(false);
    }
  }, [unitFilter, searchBerita]);

  useEffect(() => {
    const api = getApiBase();
    Promise.all([
      fetch(`${api}/api/public/units`, { headers: { Accept: "application/json" } }).then((r) => (r.ok ? r.json() : null)),
      fetch(`${api}/api/public/survei`, { headers: { Accept: "application/json" } }).then((r) => (r.ok ? r.json() : null)),
    ]).then(([uRes, sRes]) => {
      if (uRes?.data) setUnits(uRes.data);
      if (sRes?.data) {
        setSurveis(sRes.data);
        if (sRes.data.length > 0) setActiveSurvei(sRes.data[0]);
      }
    });
  }, []);

  useEffect(() => {
    loadBerita();
  }, [loadBerita]);

  async function handleSubmitMasukan(e: React.FormEvent) {
    e.preventDefault();
    setMasukanSubmitting(true);
    setMasukanError(null);
    setMasukanResult(null);
    try {
      const r = await fetch(`${getApiBase()}/api/public/masukan`, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
        },
        body: JSON.stringify({
          nama_pengirim: namaPengirim,
          kontak_pengirim: kontakPengirim || null,
          unit_id: unitMasukan ? Number(unitMasukan) : null,
          jenis_masukan: jenisMasukan,
          judul_masukan: judulMasukan,
          isi_masukan: isiMasukan,
        }),
      });
      const json = await r.json();
      if (!r.ok) throw new Error(json.message || "Gagal mengirim masukan.");
      setMasukanResult({
        kode: json.kode_referensi,
        message: json.message,
      });
      setNamaPengirim("");
      setKontakPengirim("");
      setJudulMasukan("");
      setIsiMasukan("");
    } catch (err) {
      setMasukanError(err instanceof Error ? err.message : "Terjadi kesalahan.");
    } finally {
      setMasukanSubmitting(false);
    }
  }

  async function handleSubmitSurvei(e: React.FormEvent) {
    e.preventDefault();
    if (!activeSurvei) return;
    setSurveiSubmitting(true);
    setSurveiNotice(null);
    setSurveiError(null);
    try {
      const r = await fetch(`${getApiBase()}/api/public/survei/${activeSurvei.id}/respon`, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
        },
        body: JSON.stringify({
          nama_responden: namaResponden,
          peran_responden: peranResponden,
          kontak_responden: kontakResponden,
          jawaban,
        }),
      });
      const json = await r.json();
      if (!r.ok) throw new Error(json.message || "Gagal mengirim survei.");
      setSurveiNotice(json.message);
      setNamaResponden("");
      setKontakResponden("");
      setJawaban({});
    } catch (err) {
      setSurveiError(err instanceof Error ? err.message : "Gagal mengirim survei.");
    } finally {
      setSurveiSubmitting(false);
    }
  }

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800">
      {/* Header Publik */}
      <header className="border-b border-[#e5e9f0] bg-white/95 backdrop-blur">
        <div className="mx-auto flex max-w-6xl items-center justify-between px-4 py-4 sm:px-6">
          <div className="flex items-center gap-3">
            <Image
              src="/images/logo-putra-harapan.png"
              alt="Logo Yayasan Putra Harapan"
              width={40}
              height={40}
              className="h-10 w-10 shrink-0 object-contain"
              priority
            />
            <div>
              <h1 className="text-base font-bold text-[#0b1f4b]">Portal Publik Yayasan Putra Harapan</h1>
              <p className="text-xs text-[#5b6576]">Berita Resmi, Kritik/Saran Masyarakat &amp; Survei Layanan</p>
            </div>
          </div>

          <Link
            href="/login"
            className="rounded-lg border border-[#0b1f4b]/30 bg-white px-3.5 py-2 text-xs font-semibold text-[#0b1f4b] transition hover:bg-[#0b1f4b] hover:text-white"
          >
            Login Staf / Humas
          </Link>
        </div>
      </header>

      {/* Tab Navigasi */}
      <div className="mx-auto max-w-6xl px-4 pt-6 sm:px-6">
        <div className="flex flex-wrap gap-2 border-b border-[#e5e9f0] pb-3">
          <button
            type="button"
            onClick={() => setTab("berita")}
            className={`inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-medium transition ${
              tab === "berita" ? "bg-[#0b1f4b] text-white shadow-sm" : "bg-white text-[#5b6576] border border-[#e5e9f0] hover:bg-[#eaf1ff] hover:text-[#0b1f4b]"
            }`}
          >
            <Newspaper className="h-4 w-4" />
            <span>Berita &amp; Pengumuman</span>
          </button>
          <button
            type="button"
            onClick={() => setTab("masukan")}
            className={`inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-medium transition ${
              tab === "masukan" ? "bg-[#0b1f4b] text-white shadow-sm" : "bg-white text-[#5b6576] border border-[#e5e9f0] hover:bg-[#eaf1ff] hover:text-[#0b1f4b]"
            }`}
          >
            <MessageSquarePlus className="h-4 w-4" />
            <span>Kritik, Saran &amp; Masukan</span>
          </button>
          <button
            type="button"
            onClick={() => setTab("survei")}
            className={`inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-medium transition ${
              tab === "survei" ? "bg-[#0b1f4b] text-white shadow-sm" : "bg-white text-[#5b6576] border border-[#e5e9f0] hover:bg-[#eaf1ff] hover:text-[#0b1f4b]"
            }`}
          >
            <BarChart3 className="h-4 w-4" />
            <span>Isi Survei Publik</span>
          </button>
        </div>
      </div>

      {/* Konten Tab */}
      <main className="mx-auto max-w-6xl px-4 py-6 sm:px-6">
        {tab === "berita" && (
          <div className="space-y-6">
            <div className="flex flex-col gap-3 sm:flex-row">
              <div className="relative flex-1">
                <Search className="pointer-events-none absolute left-3.5 top-2.5 h-4 w-4 text-slate-400" />
                <input
                  value={searchBerita}
                  onChange={(e) => setSearchBerita(e.target.value)}
                  placeholder="Cari berita atau pengumuman resmi..."
                  className="w-full rounded-lg border border-slate-300 bg-white py-2 pl-10 pr-4 text-sm outline-none focus:border-blue-500"
                />
              </div>
              <select
                value={unitFilter}
                onChange={(e) => setUnitFilter(e.target.value)}
                className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm sm:w-56"
              >
                <option value="">Semua Unit Yayasan</option>
                {units.map((u) => (
                  <option key={u.id} value={u.id}>
                    {u.nama_unit}
                  </option>
                ))}
              </select>
            </div>

            {loadingBerita ? (
              <p className="py-10 text-center text-sm text-slate-400">Memuat berita resmi...</p>
            ) : publikasi.length === 0 ? (
              <div className="rounded-xl border bg-white p-10 text-center text-sm text-slate-400">
                Belum ada publikasi resmi yang diterbitkan.
              </div>
            ) : (
              <div className="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                {publikasi.map((p) => (
                  <article key={p.id} className="flex flex-col justify-between rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div>
                      <div className="mb-2 flex flex-wrap items-center gap-2 text-[11px]">
                        <span className="rounded bg-blue-50 px-2 py-0.5 font-semibold text-blue-700">
                          {p.jenis_publikasi}
                        </span>
                        <span className="text-slate-500">{getUnitName(p.cakupan_unit_id)}</span>
                      </div>
                      <h2 className="text-base font-bold text-slate-900">{p.judul_publikasi}</h2>
                      <p className="mt-2 line-clamp-3 text-sm text-slate-600">{p.isi_publikasi}</p>
                    </div>
                    <div className="mt-4 flex items-center justify-between border-t border-slate-100 pt-3 text-xs text-slate-400">
                      <span>{formatTanggalWaktu(p.published_at)}</span>
                      <button
                        type="button"
                        onClick={() => setSelectedBerita(p)}
                        className="font-semibold text-blue-600 hover:underline"
                      >
                        Baca Selengkapnya
                      </button>
                    </div>
                  </article>
                ))}
              </div>
            )}
          </div>
        )}

        {tab === "masukan" && (
          <div className="mx-auto max-w-2xl rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 className="text-lg font-bold text-slate-900">Sampaikan Kritik, Saran, atau Pertanyaan</h2>
            <p className="mt-1 text-sm text-slate-500">
              Pesan Anda akan langsung diteruskan ke tim Humas unit terkait untuk ditindaklanjuti.
            </p>

            {masukanResult && (
              <div className="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
                <div className="flex items-center gap-2 font-semibold">
                  <CheckCircle2 className="h-4 w-4" />
                  <span>Terkirim — Kode Referensi: {masukanResult.kode}</span>
                </div>
                <p className="mt-1 text-xs">{masukanResult.message}</p>
              </div>
            )}

            {masukanError && (
              <div className="mt-4 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                {masukanError}
              </div>
            )}

            <form onSubmit={handleSubmitMasukan} className="mt-5 space-y-4 text-sm">
              <div className="grid gap-4 sm:grid-cols-2">
                <div>
                  <label className="mb-1 block font-medium text-slate-700">Nama Lengkap</label>
                  <input
                    required
                    value={namaPengirim}
                    onChange={(e) => setNamaPengirim(e.target.value)}
                    placeholder="Nama orang tua / masyarakat"
                    className="w-full rounded-lg border border-slate-300 px-3 py-2"
                  />
                </div>
                <div>
                  <label className="mb-1 block font-medium text-slate-700">No. WhatsApp / Email (Opsional)</label>
                  <input
                    value={kontakPengirim}
                    onChange={(e) => setKontakPengirim(e.target.value)}
                    placeholder="0812xxxx / email"
                    className="w-full rounded-lg border border-slate-300 px-3 py-2"
                  />
                </div>
              </div>

              <div className="grid gap-4 sm:grid-cols-2">
                <div>
                  <label className="mb-1 block font-medium text-slate-700">Unit Sekolah Tujuan</label>
                  <select
                    value={unitMasukan}
                    onChange={(e) => setUnitMasukan(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2"
                  >
                    <option value="">Umum / Yayasan Putra Harapan</option>
                    {units.map((u) => (
                      <option key={u.id} value={u.id}>
                        {u.nama_unit}
                      </option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="mb-1 block font-medium text-slate-700">Kategori</label>
                  <select
                    value={jenisMasukan}
                    onChange={(e) => setJenisMasukan(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2"
                  >
                    <option value="Saran">Saran</option>
                    <option value="Kritik">Kritik</option>
                    <option value="Keluhan">Keluhan Fasilitas / Layanan</option>
                    <option value="Pertanyaan">Pertanyaan Umum / PPDB</option>
                    <option value="Apresiasi">Apresiasi</option>
                  </select>
                </div>
              </div>

              <div>
                <label className="mb-1 block font-medium text-slate-700">Judul / Topik</label>
                <input
                  required
                  value={judulMasukan}
                  onChange={(e) => setJudulMasukan(e.target.value)}
                  placeholder="Ringkasan topik kritik atau saran Anda"
                  className="w-full rounded-lg border border-slate-300 px-3 py-2"
                />
              </div>

              <div>
                <label className="mb-1 block font-medium text-slate-700">Isi Masukan</label>
                <textarea
                  required
                  rows={4}
                  value={isiMasukan}
                  onChange={(e) => setIsiMasukan(e.target.value)}
                  placeholder="Tuliskan kritik, saran, atau pertanyaan Anda secara rinci..."
                  className="w-full rounded-lg border border-slate-300 px-3 py-2"
                />
              </div>

              <button
                type="submit"
                disabled={masukanSubmitting}
                className="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-5 py-2.5 font-semibold text-white hover:bg-blue-700 disabled:opacity-50"
              >
                <Send className="h-4 w-4" />
                <span>{masukanSubmitting ? "Mengirim..." : "Kirim Masukan"}</span>
              </button>
            </form>
          </div>
        )}

        {tab === "survei" && (
          <div className="mx-auto max-w-3xl space-y-6">
            {surveis.length === 0 ? (
              <div className="rounded-xl border bg-white p-10 text-center text-sm text-slate-400">
                Saat ini belum ada survei publik yang sedang dibuka.
              </div>
            ) : (
              <>
                {surveis.length > 1 && (
                  <div className="flex flex-wrap gap-2">
                    {surveis.map((s) => (
                      <button
                        key={s.id}
                        type="button"
                        onClick={() => {
                          setActiveSurvei(s);
                          setSurveiNotice(null);
                          setJawaban({});
                        }}
                        className={`rounded-lg px-3.5 py-2 text-xs font-semibold ${
                          activeSurvei?.id === s.id
                            ? "bg-blue-600 text-white"
                            : "border border-slate-200 bg-white text-slate-700 hover:bg-slate-50"
                        }`}
                      >
                        {s.judul}
                      </button>
                    ))}
                  </div>
                )}

                {activeSurvei && (
                  <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                    <span className="inline-block rounded bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-blue-700">
                      {getUnitName(activeSurvei.unit_id)}
                    </span>
                    <h2 className="mt-2 text-lg font-bold text-slate-900">{activeSurvei.judul}</h2>
                    {activeSurvei.deskripsi && (
                      <p className="mt-1 text-sm text-slate-500">{activeSurvei.deskripsi}</p>
                    )}

                    {surveiNotice && (
                      <div className="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 text-sm text-emerald-800">
                        {surveiNotice}
                      </div>
                    )}
                    {surveiError && (
                      <div className="mt-4 rounded-xl border border-red-200 bg-red-50 p-3.5 text-sm text-red-700">
                        {surveiError}
                      </div>
                    )}

                    <form onSubmit={handleSubmitSurvei} className="mt-5 space-y-5 text-sm">
                      <p className="rounded-lg border border-[#1d5fd6]/20 bg-[#eaf1ff]/60 px-3.5 py-2 text-xs text-[#0b1f4b]">
                        Survei ini mewajibkan pencantuman identitas lengkap pengisi (tidak menerima pengisian anonim).
                      </p>
                      <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div>
                          <label className="mb-1 block font-medium text-slate-700">Nama Lengkap</label>
                          <input
                            required
                            minLength={3}
                            value={namaResponden}
                            onChange={(e) => setNamaResponden(e.target.value)}
                            placeholder="Nama lengkap Anda (bukan anonim)"
                            className="w-full rounded-lg border border-slate-300 px-3 py-2"
                          />
                        </div>
                        <div>
                          <label className="mb-1 block font-medium text-slate-700">Status / Peran</label>
                          <select
                            required
                            value={peranResponden}
                            onChange={(e) => setPeranResponden(e.target.value)}
                            className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2"
                          >
                            <option value="Wali Murid">Wali Murid</option>
                            <option value="Calon Wali Murid">Calon Wali Murid</option>
                            <option value="Guru / Staf">Guru / Staf</option>
                            <option value="Masyarakat Umum">Masyarakat Umum</option>
                            <option value="Mitra Lembaga">Mitra Lembaga</option>
                          </select>
                        </div>
                        <div>
                          <label className="mb-1 block font-medium text-slate-700">No. WhatsApp / Email</label>
                          <input
                            required
                            value={kontakResponden}
                            onChange={(e) => setKontakResponden(e.target.value)}
                            placeholder="Contoh: 0812xxxx / email"
                            className="w-full rounded-lg border border-slate-300 px-3 py-2"
                          />
                        </div>
                      </div>

                      {activeSurvei.pertanyaan.map((q, idx) => (
                        <div key={q.id} className="rounded-lg border border-slate-100 bg-slate-50 p-4">
                          <p className="font-medium text-slate-800">
                            {idx + 1}. {q.teks}
                          </p>
                          {q.tipe === "rating" ? (
                            <div className="mt-2.5 flex items-center gap-2">
                              {[1, 2, 3, 4, 5].map((star) => (
                                <button
                                  key={star}
                                  type="button"
                                  onClick={() => setJawaban((prev) => ({ ...prev, [q.id]: star }))}
                                  className={`inline-flex items-center gap-1 rounded-lg border px-3 py-1.5 text-xs font-semibold transition ${
                                    Number(jawaban[q.id]) === star
                                      ? "border-amber-400 bg-amber-50 text-amber-700"
                                      : "border-slate-200 bg-white text-slate-500 hover:bg-slate-100"
                                  }`}
                                >
                                  <Star className="h-3.5 w-3.5" />
                                  <span>{star}</span>
                                </button>
                              ))}
                            </div>
                          ) : (
                            <textarea
                              rows={2}
                              value={String(jawaban[q.id] ?? "")}
                              onChange={(e) => setJawaban((prev) => ({ ...prev, [q.id]: e.target.value }))}
                              placeholder="Tuliskan jawaban atau saran Anda..."
                              className="mt-2 w-full rounded-lg border border-slate-300 bg-white px-3 py-2"
                            />
                          )}
                        </div>
                      ))}

                      <button
                        type="submit"
                        disabled={surveiSubmitting}
                        className="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-5 py-2.5 font-semibold text-white hover:bg-emerald-700 disabled:opacity-50"
                      >
                        <Send className="h-4 w-4" />
                        <span>{surveiSubmitting ? "Mengirim..." : "Kirim Jawaban Survei"}</span>
                      </button>
                    </form>
                  </div>
                )}
              </>
            )}
          </div>
        )}
      </main>

      {/* Modal Detail Berita */}
      {selectedBerita && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white p-6 shadow-xl">
            <div className="mb-2 flex items-center justify-between gap-2 text-xs text-slate-500">
              <span>
                {selectedBerita.jenis_publikasi} · {getUnitName(selectedBerita.cakupan_unit_id)}
              </span>
              <span>{formatTanggalWaktu(selectedBerita.published_at)}</span>
            </div>
            <h2 className="text-xl font-bold text-slate-900">{selectedBerita.judul_publikasi}</h2>
            <p className="mt-1 text-xs text-slate-400">Oleh {selectedBerita.penulis}</p>
            <div className="mt-4 whitespace-pre-line text-sm leading-6 text-slate-700">
              {selectedBerita.isi_publikasi}
            </div>
            {selectedBerita.tautan_dokumentasi && (
              <a
                href={selectedBerita.tautan_dokumentasi}
                target="_blank"
                rel="noreferrer"
                className="mt-4 inline-flex items-center gap-1.5 text-sm font-medium text-blue-600 hover:underline"
              >
                <ExternalLink className="h-4 w-4" />
                <span>Lihat Tautan Dokumentasi</span>
              </a>
            )}
            <div className="mt-6 flex justify-end border-t border-slate-100 pt-4">
              <button
                type="button"
                onClick={() => setSelectedBerita(null)}
                className="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium hover:bg-slate-50"
              >
                Tutup
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
