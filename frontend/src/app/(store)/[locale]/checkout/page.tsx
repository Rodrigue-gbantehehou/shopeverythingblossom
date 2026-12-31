import { notFound } from "next/navigation";
import { CheckoutScreen } from "@/components/checkout-screen";
import { getMessages, isLocale } from "@/lib/i18n";
import { privatePageMetadata } from "@/lib/seo";

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }): Promise<Metadata> {
  const { locale } = await params;
  return privatePageMetadata(getMessages(isLocale(locale) ? locale : "en").checkoutTitle);
}

export default async function CheckoutPage({ params, searchParams }: { params: Promise<{ locale: string }>; searchParams: Promise<{ order?: string | string[] }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();

  // An unpaid order opened from the order history is paid again instead of the cart.
  const { order } = await searchParams;
  return <CheckoutScreen locale={locale} retryOrderId={typeof order === "string" && /^[0-9a-f-]{36}$/i.test(order) ? order : null} />;
}
import type { Metadata } from "next";
