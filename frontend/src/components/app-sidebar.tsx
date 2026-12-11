"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import {
  LayoutDashboard,
  UserCog,
  Users,
  MessagesSquare,
  Inbox,
  CalendarDays,
  ListTodo,
  ClipboardList,
  BarChart3,
  Megaphone,
  MessageCircle,
  FileBarChart2,
  Calendar,
  UserPlus,
  Handshake,
  ClipboardCheck,
  CalendarClock,
  type LucideIcon,
} from "lucide-react";
import {
  clearCurrentUserCache,
  fetchCurrentUserWithStatus,
  getCachedCurrentUser,
} from "@/lib/current-user";

type SubMenuItem = {
  label: string;
  href: string;
  permission: string;
  icon: LucideIcon;
};

type MenuItem =
  | {
      label: string;
      href: string;
      permission: string;
      icon: LucideIcon;
      children?: never;
    }
  | {
      label: string;
      icon: LucideIcon;
      children: SubMenuItem[];
      href?: never;
      permission?: never;
    };

const menuItems: MenuItem[] = [
  {
    label: "Dashboard",
    href: "/",
    permission: "dashboard.view",
    icon: LayoutDashboard,
  },
  {
    label: "Portal Guru & PIC",
    href: "/portal-internal",
    permission: "portal_internal.view",
    icon: ClipboardCheck,
  },
  {
    label: "Pengelolaan Pengguna",
    href: "/pengguna",
    permission: "pengguna.view",
    icon: UserCog,
  },
  {
    label: "Stakeholder",
    href: "/stakeholder",
    permission: "stakeholder.view",
    icon: Users,
  },
  {
    label: "Mitra & Media",
    href: "/mitra",
    permission: "stakeholder.view",
    icon: Handshake,
  },
  {
    label: "Relasi & Donatur",
    href: "/relasi-stakeholder",
    permission: "interaksi.view",
    icon: CalendarClock,
  },
  {
    label: "Prospek PPDB",
    href: "/prospek",
    permission: "interaksi.view",
    icon: UserPlus,
  },
  {
    label: "Interaksi",
    href: "/interaksi",
    permission: "interaksi.view",
    icon: MessagesSquare,
  },
  {
    label: "Masukan",
    href: "/masukan",
    permission: "masukan.view",
    icon: Inbox,
  },
  {
    label: "Kegiatan",
    icon: CalendarDays,
    children: [
      {
        label: "Daftar Kegiatan",
        href: "/kegiatan",
        permission: "kegiatan.view",
        icon: ListTodo,
      },
      {
        label: "Perencanaan Kegiatan",
        href: "/perencanaan-kegiatan",
        permission: "perencanaan.view",
        icon: ClipboardList,
      },
      {
        label: "Kalender Agenda",
        href: "/kalender",
        permission: "perencanaan.view",
        icon: Calendar,
      },
    ],
  },
  {
    label: "Survei",
    href: "/survei",
    permission: "survei.view",
    icon: BarChart3,
  },
  {
    label: "Publikasi",
    href: "/publikasi",
    permission: "publikasi.view",
    icon: Megaphone,
  },
  {
    label: "Live Chat",
    href: "/live-chat",
    permission: "chat.view",
    icon: MessageCircle,
  },
  {
    label: "Laporan",
    href: "/laporan",
    permission: "laporan.view",
    icon: FileBarChart2,
  },
];

export default function AppSidebar() {
  const pathname = usePathname();
  const router = useRouter();

  const [permissions, setPermissions] = useState<string[]>(
    () => getCachedCurrentUser()?.permissions ?? []
  );
  const [loading, setLoading] = useState(() => !getCachedCurrentUser());

  useEffect(() => {
    let active = true;

    const fetchUserData = async () => {
      const cached = getCachedCurrentUser();
      if (cached) {
        setPermissions(cached.permissions ?? []);
        setLoading(false);
        return;
      }

      try {
        const { status, user } = await fetchCurrentUserWithStatus();
        if (!active) return;

        if (status === 401) {
          clearCurrentUserCache();
          router.replace("/login?auto_sso=1");
          return;
        }

        setPermissions(user?.permissions ?? []);
      } catch (error) {
        console.error("Gagal mengambil data user:", error);
        if (active) setPermissions([]);
      } finally {
        if (active) setLoading(false);
      }
    };

    fetchUserData();

    return () => {
      active = false;
    };
  }, [router]);

  const hasPermission = (permission: string) => permissions.includes(permission);

  const visibleMenuItems = menuItems
    .map((item) => {
      if (item.children) {
        return {
          ...item,
          children: item.children.filter((child) => hasPermission(child.permission)),
        };
      }
      return item;
    })
    .filter((item) => (item.children ? item.children.length > 0 : hasPermission(item.permission)));

  return (
    <aside className="w-full shrink-0 border-b border-[#071636] bg-gradient-to-b from-[#0b1f4b] to-[#0f2960] text-white md:flex md:min-h-screen md:w-64 md:flex-col md:border-b-0 md:border-r">
      <nav className="flex gap-2 overflow-x-auto p-4 md:flex-1 md:flex-col">
        <p className="hidden px-3 pb-2 text-xs font-semibold uppercase tracking-wider text-blue-200/70 md:block">
          Menu Utama
        </p>

        {loading ? (
          <p className="px-3 py-2 text-sm text-blue-200/75">Memuat menu...</p>
        ) : (
          visibleMenuItems.map((item) => {
            if (item.children) {
              const parentActive = item.children.some(
                (child) => pathname === child.href || pathname.startsWith(`${child.href}/`)
              );

              return (
                <div key={item.label}>
                  <div
                    className={`flex items-center gap-2.5 rounded-lg px-3 py-2.5 text-sm font-semibold ${
                      parentActive ? "text-white" : "text-blue-100/80"
                    }`}
                  >
                    <item.icon className="h-4 w-4 shrink-0" strokeWidth={1.75} />
                    <span>{item.label}</span>
                  </div>

                  <div className="ml-3 flex flex-col gap-1 border-l border-white/20 pl-3">
                    {item.children.map((child) => {
                      const active = pathname === child.href || pathname.startsWith(`${child.href}/`);

                      return (
                        <Link
                          key={child.href}
                          href={child.href}
                          className={`flex items-center gap-2.5 whitespace-nowrap rounded-lg px-3 py-2 text-sm transition ${
                            active
                              ? "relative bg-white font-semibold text-[#0b1f4b] shadow-sm before:absolute before:left-0 before:top-2 before:bottom-2 before:w-[3px] before:rounded-r before:bg-[#c9a24b]"
                              : "text-blue-100/80 hover:translate-x-0.5 hover:bg-white/10 hover:text-white"
                          }`}
                        >
                          <child.icon className="h-3.5 w-3.5 shrink-0" strokeWidth={1.75} />
                          <span>{child.label}</span>
                        </Link>
                      );
                    })}
                  </div>
                </div>
              );
            }

            const active =
              pathname === item.href ||
              (item.href !== "/" && pathname.startsWith(`${item.href}/`));

            return (
              <Link
                key={item.href}
                href={item.href}
                className={`flex items-center gap-2.5 whitespace-nowrap rounded-lg px-3 py-2.5 text-sm font-medium transition ${
                  active
                    ? "relative bg-white font-semibold text-[#0b1f4b] shadow-sm before:absolute before:left-0 before:top-2 before:bottom-2 before:w-[3px] before:rounded-r before:bg-[#c9a24b]"
                    : "text-blue-100/80 hover:translate-x-0.5 hover:bg-white/10 hover:text-white"
                }`}
              >
                <item.icon className="h-4 w-4 shrink-0" strokeWidth={1.75} />
                <span>{item.label}</span>
              </Link>
            );
          })
        )}
      </nav>

      <div className="hidden px-5 pb-5 md:block">
        <div className="h-px bg-gradient-to-r from-[#c9a24b]/70 via-[#c9a24b]/20 to-transparent" />
        <p className="mt-3 text-[0.7rem] font-semibold uppercase tracking-[0.14em] text-[#e7d29a]">
          Yayasan Putra Harapan
        </p>
        <p className="mt-0.5 text-xs text-blue-200/60">Modul Humas Terintegrasi</p>
      </div>
    </aside>
  );
}
