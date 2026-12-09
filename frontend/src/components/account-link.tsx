"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import type { Locale } from "@/lib/i18n";
import { useSession } from "@/lib/session";

export function AccountLink({ locale, label, className }: { locale: Locale; label: string; className: string }) {
  const router = useRouter();
  const { isAuthenticated, isRestoring } = useSession();
  const [pendingClick, setPendingClick] = useState(false);
  const href = `/${locale}/${isAuthenticated ? "account" : "account/login"}`;

  useEffect(() => {
    if (!pendingClick || isRestoring) return;
    setPendingClick(false);
    router.push(`/${locale}/${isAuthenticated ? "account" : "account/login"}`);
  }, [isAuthenticated, isRestoring, locale, pendingClick, router]);

  return (
    <Link
      className={className}
      href={href}
      aria-label={label}
      onClick={(event) => {
        if (!isRestoring) return;
        event.preventDefault();
        setPendingClick(true);
      }}
    >
      <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.4" /><path d="M5.5 20c.5-3.5 3-5.5 6.5-5.5s6 2 6.5 5.5" /></svg>
    </Link>
  );
}
