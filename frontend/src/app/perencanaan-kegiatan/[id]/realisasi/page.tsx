"use client";
import { useEffect } from "react";
import { useParams, useRouter } from "next/navigation";

export default function RealisasiRedirect() {
  const { id } = useParams();
  const router = useRouter();
  useEffect(() => { router.replace(`/perencanaan-kegiatan/${id}/evaluasi`); }, [id, router]);
  return null;
}
