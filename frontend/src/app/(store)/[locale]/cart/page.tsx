import { notFound } from "next/navigation";
import { CartScreen } from "@/components/cart-screen";
import { isLocale, type Locale } from "@/lib/i18n";

export default async function CartPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  return <CartScreen locale={locale as Locale} />;
}
