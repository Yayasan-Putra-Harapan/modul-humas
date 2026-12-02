"use client";

import { useEffect, useState } from "react";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

export type MdmUnit = {
  id: number;
  kode_unit: string | null;
  nama_unit: string;
  jenjang: string | null;
};

let cachedUnits: MdmUnit[] | null = null;

export function useMdmUnits() {
  const [units, setUnits] = useState<MdmUnit[]>(cachedUnits ?? []);

  useEffect(() => {
    if (cachedUnits) return;
    fetch(`${API}/api/mdm/units`, {
      credentials: "include",
      headers: { Accept: "application/json" },
    })
      .then((r) => (r.ok ? r.json() : null))
      .then((json) => {
        if (json?.data && Array.isArray(json.data)) {
          cachedUnits = json.data;
          setUnits(json.data);
        }
      })
      .catch(() => {});
  }, []);

  const getUnitName = (unitId: number | null | undefined, fallback = "Yayasan") => {
    if (!unitId) return fallback;
    const found = units.find((u) => u.id === unitId);
    return found ? found.nama_unit : `Unit #${unitId}`;
  };

  return { units, getUnitName };
}
