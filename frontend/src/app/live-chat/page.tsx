"use client";

import { useEffect, useState, useCallback } from "react";
import Link from "next/link";
import AppSidebar from "@/components/app-sidebar";
import { useMdmUnits } from "@/lib/use-mdm-units";
import {
  Plus,
  Search,
  Send,
  UserPlus,
  ArrowRightLeft,
  XCircle,
  MessageCircle,
  FilePlus2,
  Paperclip,
  GitMerge,
} from "lucide-react";
import { fetchCurrentUser } from "@/lib/current-user";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

function formatFileSize(bytes?: number | null): string {
  if (!bytes || bytes <= 0) return "";
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function getXsrfToken(): string {
  if (typeof document === "undefined") return "";
  const match = document.cookie.split("; ").find((r) => r.startsWith("XSRF-TOKEN="));
  return match ? decodeURIComponent(match.substring("XSRF-TOKEN=".length)) : "";
}

type ChatLampiran = {
  nama: string;
  mime?: string | null;
  ukuran?: number | null;
};

type ChatMessage = {
  id: number;
  chat_session_id: number;
  sender_type: "stakeholder" | "humas" | "sistem";
  sender_user_id: number | null;
  sender_name: string;
  pesan: string;
  lampiran?: ChatLampiran[] | null;
  is_read: boolean;
  created_at: string;
};

type AssignedUser = {
  id: number;
  name: string;
  role: string;
  unit_id: number | null;
};

type MasukanRingkas = {
  id: number;
  judul_masukan: string;
  status_masukan: string;
  tiket_wali_murid_id?: string | null;
  chat_sessions_count?: number;
};

type ChatSession = {
  id: number;
  kode_sesi: string;
  masukan_id?: number | null;
  masukan?: MasukanRingkas | null;
  unit_id: number | null;
  nama_pengirim: string;
  tipe_pengirim: string;
  kontak_pengirim: string | null;
  topik: string;
  kategori?: string | null;
  assigned_user_id: number | null;
  assigned_user?: AssignedUser | null;
  status: "terbuka" | "berlangsung" | "selesai";
  last_message_at: string | null;
  unread_count?: number;
  messages?: ChatMessage[];
};

type CurrentUser = {
  id: number;
  name: string;
  role: string;
  unit_id: number | null;
  is_yayasan_scope: boolean;
  permissions: string[];
};

const statusBadge: Record<string, string> = {
  terbuka: "bg-amber-100 text-amber-800",
  berlangsung: "bg-blue-100 text-blue-800",
  selesai: "bg-slate-200 text-slate-700",
};

export default function LiveChatPage() {
  const { getUnitName } = useMdmUnits();
  const [user, setUser] = useState<CurrentUser | null>(null);
  const [sessions, setSessions] = useState<ChatSession[]>([]);
  const [selected, setSelected] = useState<ChatSession | null>(null);
  const [petugas, setPetugas] = useState<AssignedUser[]>([]);
  const [assignTarget, setAssignTarget] = useState("");
  const [reply, setReply] = useState("");
  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState("");
  const [loadingList, setLoadingList] = useState(true);
  const [sending, setSending] = useState(false);
  const [feedback, setFeedback] = useState<string | null>(null);

  // Modal buat sesi baru
  const [showNewModal, setShowNewModal] = useState(false);
  const [newNama, setNewNama] = useState("");
  const [newTopik, setNewTopik] = useState("");
  const [newPesan, setNewPesan] = useState("");

  // Modal gabung ke Masukan yang sudah ada
  const [showMergeModal, setShowMergeModal] = useState(false);
  const [mergeSearch, setMergeSearch] = useState("");
  const [masukanOptions, setMasukanOptions] = useState<MasukanRingkas[]>([]);
  const [loadingMerge, setLoadingMerge] = useState(false);
  const [mergingId, setMergingId] = useState<number | null>(null);

  // Template FAQ
  const [faqs, setFaqs] = useState<Array<{ id: number; kategori: string; pertanyaan: string; jawaban: string }>>([]);
  const [showFaqModal, setShowFaqModal] = useState(false);
  const [faqKat, setFaqKat] = useState("PPDB");
  const [faqTanya, setFaqTanya] = useState("");
  const [faqJawab, setFaqJawab] = useState("");

  const loadFaqs = useCallback(async () => {
    const r = await fetch(`${API}/api/faq`, {
      credentials: "include",
      headers: { Accept: "application/json" },
    });
    if (r.ok) {
      const json = await r.json();
      setFaqs(json.data ?? []);
    }
  }, []);

  const hasPerm = (perm: string) => user?.permissions?.includes(perm) ?? false;

  useEffect(() => {
    fetchCurrentUser()
      .then((u) => {
        if (!u) return;
        setUser(u);
        if (u?.permissions?.includes("chat.assign")) {
          fetch(`${API}/api/chat/petugas`, {
            credentials: "include",
            headers: { Accept: "application/json" },
          })
            .then((r) => (r.ok ? r.json() : null))
            .then((d) => setPetugas(d?.data ?? []))
            .catch(() => {});
        }
      })
      .catch(() => {});
  }, []);

  const loadSessions = useCallback(async () => {
    setLoadingList(true);
    const params = new URLSearchParams();
    if (search) params.set("q", search);
    if (statusFilter) params.set("status", statusFilter);

    try {
      const r = await fetch(`${API}/api/chat?${params}`, {
        credentials: "include",
        headers: { Accept: "application/json" },
      });
      if (r.ok) {
        const json = await r.json();
        setSessions(json.data?.data ?? []);
      }
    } finally {
      setLoadingList(false);
    }
  }, [search, statusFilter]);

  useEffect(() => {
    loadSessions();
    loadFaqs();
  }, [loadSessions, loadFaqs]);

  const selectSession = async (sessionId: number) => {
    const r = await fetch(`${API}/api/chat/${sessionId}`, {
      credentials: "include",
      headers: { Accept: "application/json" },
    });
    if (r.ok) {
      const json = await r.json();
      setSelected(json.data);
      setAssignTarget(String(json.data?.assigned_user_id ?? ""));
      // Refresh unread count di list
      setSessions((prev) =>
        prev.map((s) => (s.id === sessionId ? { ...s, unread_count: 0 } : s))
      );
    }
  };

  const handleSendReply = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selected || !reply.trim()) return;
    setSending(true);
    try {
      const r = await fetch(`${API}/api/chat/${selected.id}/pesan`, {
        method: "POST",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
        body: JSON.stringify({ pesan: reply }),
      });
      if (r.ok) {
        setReply("");
        await selectSession(selected.id);
        await loadSessions();
      }
    } finally {
      setSending(false);
    }
  };

  const handleAssign = async () => {
    if (!selected || !assignTarget) return;
    const r = await fetch(`${API}/api/chat/${selected.id}/assign`, {
      method: "PUT",
      credentials: "include",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "X-XSRF-TOKEN": getXsrfToken(),
      },
      body: JSON.stringify({ assigned_user_id: Number(assignTarget) }),
    });
    const json = await r.json();
    if (r.ok) {
      setSelected(json.data);
      setFeedback(json.message);
      loadSessions();
    }
  };

  const handleTakeOver = async () => {
    if (!selected) return;
    const r = await fetch(`${API}/api/chat/${selected.id}/take-over`, {
      method: "PUT",
      credentials: "include",
      headers: {
        Accept: "application/json",
        "X-XSRF-TOKEN": getXsrfToken(),
      },
    });
    const json = await r.json();
    if (r.ok) {
      setSelected(json.data);
      setFeedback(json.message);
      loadSessions();
    }
  };

  const handleCloseSession = async () => {
    if (!selected) return;
    const r = await fetch(`${API}/api/chat/${selected.id}/tutup`, {
      method: "PUT",
      credentials: "include",
      headers: {
        Accept: "application/json",
        "X-XSRF-TOKEN": getXsrfToken(),
      },
    });
    const json = await r.json();
    if (r.ok) {
      setSelected(json.data);
      setFeedback(json.message);
      loadSessions();
    }
  };

  const handleConvertChat = async (target: "interaksi" | "masukan", masukanId?: number) => {
    if (!selected) return;
    const r = await fetch(`${API}/api/chat/${selected.id}/konversi`, {
      method: "POST",
      credentials: "include",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "X-XSRF-TOKEN": getXsrfToken(),
      },
      body: JSON.stringify(masukanId ? { target, masukan_id: masukanId } : { target }),
    });
    const json = await r.json();
    if (r.ok) {
      setFeedback(
        masukanId
          ? `Percakapan digabungkan ke Masukan #${masukanId}.`
          : target === "masukan"
            ? "Percakapan berhasil dicatat sebagai Masukan baru."
            : "Percakapan berhasil dicatat ke riwayat Interaksi."
      );
      setShowMergeModal(false);
      selectSession(selected.id);
      loadSessions();
    } else {
      setFeedback(json.message ?? "Gagal mengonversi percakapan.");
    }
  };

  const loadMasukanOptions = useCallback(async (q: string) => {
    setLoadingMerge(true);
    try {
      const params = new URLSearchParams();
      if (q.trim()) params.set("q", q.trim());
      const r = await fetch(`${API}/api/masukan?${params}`, {
        credentials: "include",
        headers: { Accept: "application/json" },
      });
      if (r.ok) {
        const json = await r.json();
        setMasukanOptions(json?.data?.data ?? []);
      }
    } finally {
      setLoadingMerge(false);
    }
  }, []);

  const openMergeModal = () => {
    setMergeSearch("");
    setShowMergeModal(true);
    loadMasukanOptions("");
  };

  const handleCreateSession = async (e: React.FormEvent) => {
    e.preventDefault();
    const r = await fetch(`${API}/api/chat`, {
      method: "POST",
      credentials: "include",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "X-XSRF-TOKEN": getXsrfToken(),
      },
      body: JSON.stringify({
        nama_pengirim: newNama,
        topik: newTopik,
        pesan_awal: newPesan || undefined,
      }),
    });
    if (r.ok) {
      const json = await r.json();
      setShowNewModal(false);
      setNewNama("");
      setNewTopik("");
      setNewPesan("");
      await loadSessions();
      if (json.data?.id) {
        selectSession(json.data.id);
      }
    }
  };

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex">
      <AppSidebar />

      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h1 className="text-2xl font-bold text-[#0b1f4b]">Live Chat Stakeholder</h1>
            <p className="mt-1 text-sm text-[#5b6576]">
              Komunikasi langsung dengan wali murid dan stakeholder sesuai cakupan unit.
            </p>
          </div>
          {hasPerm("chat.send_message") && (
            <button
              onClick={() => setShowNewModal(true)}
              className="flex items-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700"
            >
              <Plus className="h-4 w-4" strokeWidth={2} />
              <span>Mulai Sesi Baru</span>
            </button>
          )}
        </div>

        {feedback && (
          <div className="mb-4 flex items-center justify-between rounded-lg border border-blue-200 bg-blue-50 px-4 py-2 text-sm text-blue-800">
            <span>{feedback}</span>
            <button onClick={() => setFeedback(null)} className="text-xs underline">
              Tutup
            </button>
          </div>
        )}

        <div className="grid gap-6 lg:grid-cols-3">
          {/* Daftar Sesi */}
          <div className="rounded-xl border bg-white p-4 shadow-sm lg:col-span-1">
            <div className="mb-3 space-y-2">
              <div className="relative">
                <Search className="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-slate-400" strokeWidth={1.75} />
                <input
                  type="text"
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  placeholder="Cari pengirim / topik..."
                  className="w-full rounded-lg border border-slate-300 py-2 pl-9 pr-3 text-sm outline-none focus:border-blue-500"
                />
              </div>
              <select
                value={statusFilter}
                onChange={(e) => setStatusFilter(e.target.value)}
                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500"
              >
                <option value="">Semua Status</option>
                <option value="terbuka">Terbuka</option>
                <option value="berlangsung">Berlangsung</option>
                <option value="selesai">Selesai</option>
              </select>
            </div>

            <div className="max-h-[540px] space-y-2 overflow-y-auto">
              {loadingList ? (
                <p className="py-8 text-center text-sm text-slate-400">Memuat percakapan...</p>
              ) : sessions.length === 0 ? (
                <p className="py-8 text-center text-sm text-slate-400">Belum ada sesi percakapan.</p>
              ) : (
                sessions.map((s) => (
                  <button
                    key={s.id}
                    onClick={() => selectSession(s.id)}
                    className={`w-full rounded-lg border p-3 text-left transition ${
                      selected?.id === s.id
                        ? "border-blue-500 bg-blue-50"
                        : "border-slate-200 hover:bg-slate-50"
                    }`}
                  >
                    <div className="flex items-center justify-between gap-2">
                      <span className="truncate font-semibold text-sm">{s.nama_pengirim}</span>
                      <span className={`rounded-full px-2 py-0.5 text-[11px] font-medium ${statusBadge[s.status] ?? "bg-slate-100"}`}>
                        {s.status}
                      </span>
                    </div>
                    <p className="mt-1 truncate text-xs text-slate-600">{s.topik}</p>
                    <div className="mt-2 flex items-center justify-between gap-2 text-[11px] text-slate-400">
                      <span className="truncate">
                        {s.kategori ? `${s.kategori.toUpperCase()} · ` : ""}
                        {getUnitName(s.unit_id)}
                      </span>
                      {(s.unread_count ?? 0) > 0 && (
                        <span className="rounded-full bg-red-500 px-1.5 py-0.5 font-semibold text-white">
                          {s.unread_count} baru
                        </span>
                      )}
                    </div>
                  </button>
                ))
              )}
            </div>
          </div>

          {/* Ruang Percakapan */}
          <div className="flex flex-col rounded-xl border bg-white shadow-sm lg:col-span-2 min-h-[580px]">
            {!selected ? (
              <div className="flex flex-1 flex-col items-center justify-center gap-2 p-8 text-sm text-slate-400">
                <MessageCircle className="h-8 w-8 text-slate-300" strokeWidth={1.5} />
                <span>Pilih percakapan di sebelah kiri untuk melihat dan membalas pesan.</span>
              </div>
            ) : (
              <>
                {/* Header Sesi */}
                <div className="border-b p-4">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                      <div className="flex flex-wrap items-center gap-2">
                        <h2 className="font-semibold text-base text-[#0b1f4b]">{selected.nama_pengirim}</h2>
                        {selected.kategori && (
                          <span className="rounded-full bg-[#eaf1ff] px-2.5 py-0.5 text-[11px] font-semibold uppercase text-[#1d5fd6]">
                            {selected.kategori}
                          </span>
                        )}
                      </div>
                      <p className="text-xs text-slate-500">
                        {selected.topik} · {selected.kode_sesi} ·{" "}
                        {selected.assigned_user ? `Ditangani: ${selected.assigned_user.name}` : "Belum ditugaskan"}
                      </p>
                      {selected.masukan && (
                        <Link
                          href={`/masukan/${selected.masukan.id}`}
                          className="mt-1 inline-flex items-center gap-1.5 rounded-md border border-[#1d5fd6]/20 bg-[#eaf1ff] px-2 py-0.5 text-[11px] font-medium text-[#0b1f4b] hover:underline"
                        >
                          <GitMerge className="h-3 w-3 text-[#1d5fd6]" />
                          <span>
                            Masukan #{selected.masukan.id}: {selected.masukan.judul_masukan} ({selected.masukan.status_masukan})
                          </span>
                        </Link>
                      )}
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                      {hasPerm("interaksi.create") && (
                        <>
                          <button
                            onClick={() => handleConvertChat("interaksi")}
                            className="flex items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-medium text-blue-700 hover:bg-blue-100"
                          >
                            <FilePlus2 className="h-3.5 w-3.5" strokeWidth={1.75} />
                            <span>Catat ke Interaksi</span>
                          </button>
                          {!selected.masukan && (
                            <button
                              onClick={() => handleConvertChat("masukan")}
                              className="flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-medium text-emerald-700 hover:bg-emerald-100"
                            >
                              <FilePlus2 className="h-3.5 w-3.5" strokeWidth={1.75} />
                              <span>Jadikan Masukan</span>
                            </button>
                          )}
                          <button
                            onClick={openMergeModal}
                            className="flex items-center gap-1.5 rounded-lg border border-[#1d5fd6]/30 bg-[#eaf1ff] px-3 py-1.5 text-xs font-medium text-[#0b1f4b] hover:bg-[#dce8ff]"
                          >
                            <GitMerge className="h-3.5 w-3.5 text-[#1d5fd6]" strokeWidth={1.75} />
                            <span>{selected.masukan ? "Gabung Masukan Lain" : "Gabung ke Masukan"}</span>
                          </button>
                        </>
                      )}
                      {hasPerm("chat.take_over") && selected.status !== "selesai" && (
                        <button
                          onClick={handleTakeOver}
                          className="flex items-center gap-1.5 rounded-lg border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-medium text-amber-800 hover:bg-amber-100"
                        >
                          <ArrowRightLeft className="h-3.5 w-3.5" strokeWidth={1.75} />
                          <span>Ambil Alih</span>
                        </button>
                      )}
                      {hasPerm("chat.send_message") && selected.status !== "selesai" && (
                        <button
                          onClick={handleCloseSession}
                          className="flex items-center gap-1.5 rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-100"
                        >
                          <XCircle className="h-3.5 w-3.5" strokeWidth={1.75} />
                          <span>Tutup Sesi</span>
                        </button>
                      )}
                    </div>
                  </div>

                  {/* Kontrol Assign khusus Humas Yayasan */}
                  {hasPerm("chat.assign") && selected.status !== "selesai" && petugas.length > 0 && (
                    <div className="mt-3 flex items-center gap-2 border-t pt-3">
                      <select
                        value={assignTarget}
                        onChange={(e) => setAssignTarget(e.target.value)}
                        className="rounded-lg border border-slate-300 px-3 py-1.5 text-xs outline-none"
                      >
                        <option value="">-- Tugaskan ke Petugas Humas --</option>
                        {petugas.map((p) => (
                          <option key={p.id} value={p.id}>
                            {p.name} ({p.unit_id ? `Unit #${p.unit_id}` : "Yayasan"})
                          </option>
                        ))}
                      </select>
                      <button
                        onClick={handleAssign}
                        disabled={!assignTarget}
                        className="flex items-center gap-1.5 rounded-lg bg-[#0b1f4b] px-3 py-1.5 text-xs font-medium text-white transition hover:bg-[#1d5fd6] disabled:opacity-40"
                      >
                        <UserPlus className="h-3.5 w-3.5" strokeWidth={1.75} />
                        <span>Tugaskan</span>
                      </button>
                    </div>
                  )}
                </div>

                {/* Daftar Pesan */}
                <div className="flex-1 space-y-3 overflow-y-auto p-4 max-h-[400px]">
                  {(selected.messages ?? []).map((m) => {
                    if (m.sender_type === "sistem") {
                      return (
                        <div key={m.id} className="text-center text-xs text-slate-400 italic">
                          {m.pesan}
                        </div>
                      );
                    }
                    const isHumas = m.sender_type === "humas";
                    return (
                      <div
                        key={m.id}
                        className={`flex flex-col ${isHumas ? "items-end" : "items-start"}`}
                      >
                        <span className="mb-1 text-[11px] text-slate-400">{m.sender_name}</span>
                        <div
                          className={`max-w-[75%] rounded-xl px-4 py-2.5 text-sm ${
                            isHumas
                              ? "bg-[#1d5fd6] text-white"
                              : "bg-slate-100 text-slate-800"
                          }`}
                        >
                          <p className="whitespace-pre-line">{m.pesan}</p>
                          {Array.isArray(m.lampiran) && m.lampiran.length > 0 && (
                            <div
                              className={`mt-2 space-y-1 border-t pt-2 text-[11px] ${
                                isHumas ? "border-white/20 text-blue-100" : "border-slate-200 text-slate-600"
                              }`}
                            >
                              {m.lampiran.map((att, idx) => (
                                <div key={idx} className="flex items-center gap-1.5">
                                  <Paperclip className="h-3 w-3 shrink-0" />
                                  <span className="truncate font-medium">{att.nama}</span>
                                  {(att.mime || att.ukuran) && (
                                    <span className="opacity-75">
                                      ({[att.mime, formatFileSize(att.ukuran)].filter(Boolean).join(", ")})
                                    </span>
                                  )}
                                </div>
                              ))}
                            </div>
                          )}
                        </div>
                      </div>
                    );
                  })}
                </div>

                {/* Input Balasan + Template FAQ */}
                {hasPerm("chat.send_message") && selected.status !== "selesai" ? (
                  <div className="border-t">
                    <div className="flex flex-wrap items-center justify-between gap-2 bg-slate-50 px-4 py-2">
                      <select
                        value=""
                        onChange={(e) => {
                          const picked = faqs.find((f) => String(f.id) === e.target.value);
                          if (picked) setReply((prev) => (prev ? `${prev} ${picked.jawaban}` : picked.jawaban));
                        }}
                        className="rounded border border-slate-300 bg-white px-2.5 py-1 text-xs text-slate-700 outline-none"
                      >
                        <option value="">-- Sisipkan Jawaban Cepat (FAQ) --</option>
                        {faqs.map((f) => (
                          <option key={f.id} value={f.id}>
                            [{f.kategori}] {f.pertanyaan}
                          </option>
                        ))}
                      </select>
                      <button
                        type="button"
                        onClick={() => setShowFaqModal(true)}
                        className="text-xs font-medium text-blue-600 hover:underline"
                      >
                        + Tambah Template FAQ
                      </button>
                    </div>
                    <form onSubmit={handleSendReply} className="flex gap-2 p-4">
                    <input
                      type="text"
                      value={reply}
                      onChange={(e) => setReply(e.target.value)}
                      placeholder="Tulis balasan untuk stakeholder..."
                      className="flex-1 rounded-lg border border-slate-300 px-4 py-2 text-sm outline-none focus:border-blue-500"
                    />
                    <button
                      type="submit"
                      disabled={sending || !reply.trim()}
                      className="flex items-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50"
                    >
                      <Send className="h-3.5 w-3.5" strokeWidth={1.75} />
                      <span>{sending ? "Mengirim..." : "Kirim"}</span>
                    </button>
                    </form>
                  </div>
                ) : (
                  <div className="border-t p-3 text-center text-xs text-slate-400">
                    {selected.status === "selesai"
                      ? "Sesi percakapan ini telah selesai."
                      : "Anda tidak memiliki izin untuk mengirim pesan."}
                  </div>
                )}
              </>
            )}
          </div>
        </div>

        {/* Modal Sesi Baru */}
        {showNewModal && (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-lg">
              <h2 className="mb-4 text-lg font-bold">Mulai Sesi Live Chat</h2>
              <form onSubmit={handleCreateSession} className="space-y-4">
                <div>
                  <label className="mb-1 block text-sm font-medium">Nama Stakeholder / Wali Murid</label>
                  <input
                    required
                    value={newNama}
                    onChange={(e) => setNewNama(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    placeholder="Contoh: Ibu Rina (Wali Murid)"
                  />
                </div>
                <div>
                  <label className="mb-1 block text-sm font-medium">Topik Percakapan</label>
                  <input
                    required
                    value={newTopik}
                    onChange={(e) => setNewTopik(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    placeholder="Contoh: Informasi Jadwal PPDB"
                  />
                </div>
                <div>
                  <label className="mb-1 block text-sm font-medium">Pesan Awal (Opsional)</label>
                  <textarea
                    value={newPesan}
                    onChange={(e) => setNewPesan(e.target.value)}
                    rows={3}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    placeholder="Pesan pembuka..."
                  />
                </div>
                <div className="flex justify-end gap-2">
                  <button
                    type="button"
                    onClick={() => setShowNewModal(false)}
                    className="rounded-lg border px-4 py-2 text-sm"
                  >
                    Batal
                  </button>
                  <button
                    type="submit"
                    className="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700"
                  >
                    Buat Sesi
                  </button>
                </div>
              </form>
            </div>
          </div>
        )}
        {/* Modal Gabung ke Masukan Induk (Banyak Chat -> 1 Masukan) */}
        {showMergeModal && selected && (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div className="w-full max-w-lg rounded-xl bg-white p-6 shadow-xl">
              <div className="mb-3 flex items-start justify-between gap-2">
                <div>
                  <h2 className="text-lg font-bold text-[#0b1f4b]">Gabungkan ke Masukan yang Ada</h2>
                  <p className="mt-0.5 text-xs text-slate-500">
                    Chat bertopik/kasus sama cukup dihitung sebagai 1 Masukan agar laporan tidak ganda.
                  </p>
                </div>
                <button
                  type="button"
                  onClick={() => setShowMergeModal(false)}
                  className="rounded border px-2 py-1 text-xs text-slate-500 hover:bg-slate-50"
                >
                  Tutup
                </button>
              </div>

              <div className="mb-3 flex gap-2">
                <input
                  type="text"
                  value={mergeSearch}
                  onChange={(e) => {
                    setMergeSearch(e.target.value);
                    loadMasukanOptions(e.target.value);
                  }}
                  placeholder="Cari judul kasus masukan..."
                  className="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-[#1d5fd6]"
                />
              </div>

              <div className="max-h-72 space-y-2 overflow-y-auto pr-1">
                {loadingMerge ? (
                  <p className="py-6 text-center text-xs text-slate-400">Memuat daftar masukan...</p>
                ) : masukanOptions.filter((m) => m.id !== selected.masukan_id).length === 0 ? (
                  <p className="py-6 text-center text-xs text-slate-400">
                    Tidak ada masukan lain yang cocok.
                  </p>
                ) : (
                  masukanOptions
                    .filter((m) => m.id !== selected.masukan_id)
                    .map((m) => (
                      <div
                        key={m.id}
                        className="flex items-center justify-between gap-3 rounded-lg border border-slate-200 p-3 hover:bg-[#f6f8fc]"
                      >
                        <div className="min-w-0">
                          <p className="truncate text-sm font-semibold text-[#0b1f4b]">
                            #{m.id} · {m.judul_masukan}
                          </p>
                          <p className="mt-0.5 text-xs text-slate-500">
                            Status: <span className="capitalize">{m.status_masukan}</span>
                            {typeof m.chat_sessions_count === "number" &&
                              ` · ${m.chat_sessions_count} percakapan`}
                          </p>
                        </div>
                        <button
                          type="button"
                          disabled={mergingId === m.id}
                          onClick={async () => {
                            setMergingId(m.id);
                            try {
                              await handleConvertChat("masukan", m.id);
                            } finally {
                              setMergingId(null);
                            }
                          }}
                          className="shrink-0 rounded-lg bg-[#0b1f4b] px-3 py-1.5 text-xs font-medium text-white transition hover:bg-[#1d5fd6] disabled:opacity-50"
                        >
                          {mergingId === m.id ? "Memproses..." : "Gabungkan"}
                        </button>
                      </div>
                    ))
                )}
              </div>
            </div>
          </div>
        )}
        {/* Modal Tambah Template FAQ */}
        {showFaqModal && (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-lg">
              <h2 className="mb-4 text-lg font-bold">Tambah Template FAQ</h2>
              <form
                onSubmit={async (e) => {
                  e.preventDefault();
                  const r = await fetch(`${API}/api/faq`, {
                    method: "POST",
                    credentials: "include",
                    headers: {
                      "Content-Type": "application/json",
                      Accept: "application/json",
                      "X-XSRF-TOKEN": getXsrfToken(),
                    },
                    body: JSON.stringify({ kategori: faqKat, pertanyaan: faqTanya, jawaban: faqJawab }),
                  });
                  if (r.ok) {
                    setShowFaqModal(false);
                    setFaqTanya("");
                    setFaqJawab("");
                    loadFaqs();
                  }
                }}
                className="space-y-3 text-sm"
              >
                <input value={faqKat} onChange={(e) => setFaqKat(e.target.value)} placeholder="Kategori (mis. PPDB, SPP)" className="w-full rounded-lg border px-3 py-2" />
                <input required value={faqTanya} onChange={(e) => setFaqTanya(e.target.value)} placeholder="Pertanyaan singkat" className="w-full rounded-lg border px-3 py-2" />
                <textarea required value={faqJawab} onChange={(e) => setFaqJawab(e.target.value)} placeholder="Template jawaban standar..." rows={3} className="w-full rounded-lg border px-3 py-2" />
                <div className="flex justify-end gap-2 pt-2">
                  <button type="button" onClick={() => setShowFaqModal(false)} className="rounded-lg border px-4 py-2">Batal</button>
                  <button type="submit" className="rounded-lg bg-blue-600 px-4 py-2 font-medium text-white">Simpan FAQ</button>
                </div>
              </form>
            </div>
          </div>
        )}
      </main>
    </div>
  );
}
