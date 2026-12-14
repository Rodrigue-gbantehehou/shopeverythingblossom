import { notFound } from "next/navigation";
import { CheckoutScreen } from "@/components/checkout-screen";
import { isLocale } from "@/lib/i18n";

export const metadata: Metadata = { robots: { index: false, follow: false } };

export default async function CheckoutPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();

  return <CheckoutScreen locale={locale} />;
}
import type { Metadata } from "next";
