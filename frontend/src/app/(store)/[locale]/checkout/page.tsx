import { notFound } from "next/navigation";
import { CheckoutScreen } from "@/components/checkout-screen";
import { isLocale } from "@/lib/i18n";

export const metadata: Metadata = { robots: { index: false, follow: false } };

export default async function CheckoutPage({ params, searchParams }: { params: Promise<{ locale: string }>; searchParams: Promise<{ order?: string | string[] }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();

  // An unpaid order opened from the order history is paid again instead of the cart.
  const { order } = await searchParams;
  return <CheckoutScreen locale={locale} retryOrderId={typeof order === "string" && /^[0-9a-f-]{36}$/i.test(order) ? order : null} />;
}
import type { Metadata } from "next";
