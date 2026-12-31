import { notFound } from "next/navigation";
import { AccountDashboard } from "@/components/account-dashboard";
import { getMessages, isLocale } from "@/lib/i18n";
import { privatePageMetadata } from "@/lib/seo";

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }): Promise<Metadata> {
  const { locale } = await params;
  return privatePageMetadata(getMessages(isLocale(locale) ? locale : "en").accountOverview);
}

export default async function AccountPage({ params, searchParams }: { params: Promise<{ locale: string }>; searchParams: Promise<{ tab?: string }> }) {
  const { locale } = await params;
  const query = await searchParams;
  if (!isLocale(locale)) notFound();
  const initialTab = query.tab === "addresses" || query.tab === "orders" || query.tab === "wishlist" || query.tab === "settings" ? query.tab : "profile";
  return <AccountDashboard locale={locale} initialTab={initialTab} />;
}
import type { Metadata } from "next";
