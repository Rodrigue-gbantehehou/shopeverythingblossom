import { notFound } from "next/navigation";
import { WishlistScreen } from "@/components/wishlist-screen";
import { isLocale, type Locale } from "@/lib/i18n";

export default async function WishlistPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  return <WishlistScreen locale={locale as Locale} />;
}
