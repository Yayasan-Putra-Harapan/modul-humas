const bulanIndo = [
  "Januari", "Februari", "Maret", "April", "Mei", "Juni",
  "Juli", "Agustus", "September", "Oktober", "November", "Desember",
];

export function formatTanggal(val: string | null | undefined, fallback = "-"): string {
  if (!val) return fallback;
  const isoMatch = val.match(/^(\d{4})-(\d{2})-(\d{2})/);
  if (isoMatch) {
    const year = Number(isoMatch[1]);
    const month = Number(isoMatch[2]) - 1;
    const day = Number(isoMatch[3]);
    if (month >= 0 && month < 12) {
      return `${day} ${bulanIndo[month]} ${year}`;
    }
  }
  const d = new Date(val);
  if (Number.isNaN(d.getTime())) return val;
  return `${d.getDate()} ${bulanIndo[d.getMonth()]} ${d.getFullYear()}`;
}

export function formatTanggalWaktu(val: string | null | undefined, fallback = "-"): string {
  if (!val) return fallback;
  const dtMatch = val.match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/);
  if (dtMatch) {
    const year = Number(dtMatch[1]);
    const month = Number(dtMatch[2]) - 1;
    const day = Number(dtMatch[3]);
    const hh = dtMatch[4];
    const mm = dtMatch[5];
    if (month >= 0 && month < 12) {
      return `${day} ${bulanIndo[month]} ${year}, ${hh}:${mm}`;
    }
  }
  return formatTanggal(val, fallback);
}
