import { notFound } from "next/navigation";
import { AdminConsole } from "@/components/admin-console";
import "@/app/admin-theme.css";
import { isLocale, type Locale } from "@/lib/i18n";
import type { ReactNode } from "react";

export const metadata: Metadata = { robots: { index: false, follow: false } };

export default async function AdminLayout({ params, children }: { params: Promise<{ locale: string }>; children: ReactNode }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  return <><AdminConsole locale={locale as Locale} />{children}</>;
}
import type { Metadata } from "next";
