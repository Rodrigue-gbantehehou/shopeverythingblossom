import { notFound } from "next/navigation";
import { AdminConsole } from "@/components/admin-console";
import { isLocale, type Locale } from "@/lib/i18n";
import type { ReactNode } from "react";

export default async function AdminLayout({ params, children }: { params: Promise<{ locale: string }>; children: ReactNode }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  return <><AdminConsole locale={locale as Locale} />{children}</>;
}
