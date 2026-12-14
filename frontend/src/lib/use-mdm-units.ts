"use client";

import { useEffect, useState } from "react";
import { API } from "@/lib/api";

export type MdmUnit = {
  id: number;
  kode_unit: string | null;
  nama_unit: string;
  jenjang: string | null;
};

/**
 * Daftar unit standar Yayasan Putra Harapan sebagai cadangan agar tampilan
 * langsung menampilkan nama jenjang (PG, TK, SD, SMP, SMA, Boarding, TPA)
 * sebelum respons API MDM diterima atau saat MDM sementara offline.
 */
export const DEFAULT_MDM_UNITS: MdmUnit[] = [
  { id: 1, kode_unit: "PG", nama_unit: "Playgroup Putra Harapan", jenjang: "PG" },
  { id: 2, kode_unit: "TK", nama_unit: "TK Putra Harapan", jenjang: "TK" },
  { id: 3, kode_unit: "SD", nama_unit: "SD Putra Harapan", jenjang: "SD" },
  { id: 4, kode_unit: "SMP", nama_unit: "SMP Putra Harapan", jenjang: "SMP" },
  { id: 5, kode_unit: "SMA", nama_unit: "SMA Putra Harapan", jenjang: "SMA" },
  { id: 6, kode_unit: "BOARDING", nama_unit: "Boarding School Putra Harapan", jenjang: "BOARDING" },
  { id: 7, kode_unit: "TPA", nama_unit: "Taman Penitipan Anak", jenjang: "TPA" },
];

let cachedUnits: MdmUnit[] | null = null;
let inflightUnitsPromise: Promise<MdmUnit[] | null> | null = null;

async function fetchUnitsFromEndpoint(url: string, withCredentials: boolean): Promise<MdmUnit[] | null> {
  try {
    const res = await fetch(url, {
      credentials: withCredentials ? "include" : "omit",
      headers: { Accept: "application/json" },
    });
    if (!res.ok) return null;
    const json = await res.json();
    if (Array.isArray(json?.data) && json.data.length > 0) {
      return json.data;
    }
  } catch {
    // Abaikan kegagalan jaringan dan lanjutkan ke fallback
  }
  return null;
}

function loadMdmUnitsOnce(): Promise<MdmUnit[] | null> {
  if (cachedUnits) return Promise.resolve(cachedUnits);
  if (!inflightUnitsPromise) {
    inflightUnitsPromise = (async () => {
      const liveUnits =
        (await fetchUnitsFromEndpoint(`${API}/api/mdm/units`, true)) ??
        (await fetchUnitsFromEndpoint(`${API}/api/public/units`, false));

      if (liveUnits) {
        cachedUnits = liveUnits;
      }
      inflightUnitsPromise = null;
      return liveUnits;
    })();
  }
  return inflightUnitsPromise;
}

/**
 * Menerjemahkan unit_id menjadi nama unit yang mudah dibaca,
 * menggunakan data MDM terbaru atau fallback jenjang standar Yayasan.
 */
export function resolveUnitName(
  units: MdmUnit[],
  unitId: number | string | null | undefined,
  fallback = "Yayasan"
): string {
  if (unitId === null || unitId === undefined || unitId === "") return fallback;
  const numericId = Number(unitId);
  const found =
    units.find((u) => Number(u.id) === numericId) ??
    DEFAULT_MDM_UNITS.find((u) => u.id === numericId);
  return found ? found.nama_unit : `Unit #${unitId}`;
}

export function useMdmUnits() {
  const [units, setUnits] = useState<MdmUnit[]>(cachedUnits ?? DEFAULT_MDM_UNITS);

  useEffect(() => {
    let active = true;
    loadMdmUnitsOnce().then((liveUnits) => {
      if (active && liveUnits) {
        setUnits(liveUnits);
      }
    });
    return () => {
      active = false;
    };
  }, []);

  const getUnitName = (unitId: number | string | null | undefined, fallback = "Yayasan") =>
    resolveUnitName(units, unitId, fallback);

  return { units, getUnitName };
}
