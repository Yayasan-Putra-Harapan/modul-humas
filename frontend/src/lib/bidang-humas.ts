export const BIDANG_HUMAS_OPTIONS = [
  { value: "antar_jenjang", label: "Hubungan Antar Jenjang" },
  { value: "hubungan_masyarakat", label: "Hubungan Masyarakat Sekitar" },
  { value: "kerja_sama_lembaga", label: "Kerja Sama Lembaga Lain" },
  { value: "marketing_ppdb", label: "Divisi Marketing & PPDB" },
  { value: "lembaga_zis", label: "Lembaga Zakat, Infak & Sedekah (ZIS)" },
  { value: "masjid_sekolah", label: "Masjid di Lingkungan Sekolah (3 Masjid)" },
  { value: "parenting", label: "Kegiatan Parenting Sekolah" },
  { value: "lainnya", label: "Bidang Humas Lainnya" },
] as const;

const labelMap: Record<string, string> = Object.fromEntries(
  BIDANG_HUMAS_OPTIONS.map((opt) => [opt.value, opt.label])
);

export function getBidangHumasLabel(value?: string | null): string {
  if (!value) return "-";
  return labelMap[value] ?? value.replace(/_/g, " ");
}
