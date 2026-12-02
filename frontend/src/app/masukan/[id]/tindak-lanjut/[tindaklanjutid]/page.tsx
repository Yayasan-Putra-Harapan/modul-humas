"use client";
import { useEffect } from "react";
import { useParams, useRouter } from "next/navigation";

export default function DetailTindakLanjutRedirect() {
  const { id } = useParams();
  const router = useRouter();
  useEffect(() => { router.replace(`/masukan/${id}/tindak-lanjut`); }, [id, router]);
  return null;
}
