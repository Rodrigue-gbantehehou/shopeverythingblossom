import { notFound } from "next/navigation";
import { CartScreen } from "@/components/cart-screen";
import { getMessages, isLocale, type Locale } from "@/lib/i18n";
import { privatePageMetadata } from "@/lib/seo";

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }): Promise<Metadata> {
  const { locale } = await params;
  return privatePageMetadata(getMessages(isLocale(locale) ? locale : "en").cartTitle);
}

export default async function CartPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  return <CartScreen locale={locale as Locale} />;
}
import type { Metadata } from "next";
