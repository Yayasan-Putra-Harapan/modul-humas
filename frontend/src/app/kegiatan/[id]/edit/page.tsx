"use client";
import { useEffect } from "react";
import { useParams, useRouter } from "next/navigation";

export default function KegiatanEditRedirect() {
  const { id } = useParams();
  const router = useRouter();
  useEffect(() => { router.replace(`/perencanaan-kegiatan/${id}/edit`); }, [id, router]);
  return null;
}
