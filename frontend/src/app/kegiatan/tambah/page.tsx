"use client";
import { useEffect } from "react";
import { useRouter } from "next/navigation";

export default function KegiatanTambahRedirect() {
  const router = useRouter();
  useEffect(() => { router.replace("/perencanaan-kegiatan/tambah"); }, [router]);
  return null;
}
