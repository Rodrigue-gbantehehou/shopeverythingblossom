import { notFound } from "next/navigation";
import { AccountDashboard } from "@/components/account-dashboard";
import { isLocale } from "@/lib/i18n";

export const metadata: Metadata = { robots: { index: false, follow: false } };

export default async function AccountPage({ params, searchParams }: { params: Promise<{ locale: string }>; searchParams: Promise<{ tab?: string }> }) {
  const { locale } = await params;
  const query = await searchParams;
  if (!isLocale(locale)) notFound();
  const initialTab = query.tab === "addresses" || query.tab === "orders" || query.tab === "wishlist" || query.tab === "settings" ? query.tab : "profile";
  return <AccountDashboard locale={locale} initialTab={initialTab} />;
}
import type { Metadata } from "next";
