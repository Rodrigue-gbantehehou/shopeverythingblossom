import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { AccountOrdersScreen } from "@/components/account-orders-screen";
import { getMessages, isLocale } from "@/lib/i18n";

export async function generateMetadata({ params }: { params: Promise<{ locale: string; id: string }> }): Promise<Metadata> {
  const { locale: rawLocale } = await params;
  if (!isLocale(rawLocale)) return {};
  return { title: getMessages(rawLocale).orderDetailsLabel, robots: { index: false, follow: false } };
}

export default async function AccountOrderPage({ params }: { params: Promise<{ locale: string; id: string }> }) {
  const { locale: rawLocale, id } = await params;
  if (!isLocale(rawLocale)) notFound();
  return <AccountOrdersScreen locale={rawLocale} orderId={id} />;
}
