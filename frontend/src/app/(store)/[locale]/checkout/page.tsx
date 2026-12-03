import { notFound } from "next/navigation";
import { CheckoutScreen } from "@/components/checkout-screen";
import { isLocale } from "@/lib/i18n";

export default async function CheckoutPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();

  return <CheckoutScreen locale={locale} />;
}
