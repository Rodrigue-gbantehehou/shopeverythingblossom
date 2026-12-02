import type { Metadata } from "next";
import type { ReactNode } from "react";
import { notFound } from "next/navigation";
import { SiteHeader } from "@/components/site-header";
import { SiteFooter } from "@/components/site-footer";
import { StoreChrome } from "@/components/store-chrome";
import { NewsletterModal } from "@/components/newsletter-modal";
import { TemplateMotion } from "@/components/template-motion";
import { CartProvider } from "@/lib/cart";
import { getMessages, isLocale, type Locale } from "@/lib/i18n";
import { SessionProvider } from "@/lib/session";
import { WishlistProvider } from "@/lib/wishlist";
import { getSiteUrl } from "@/lib/site-url";
import { Poppins } from "next/font/google";
import { cookies } from "next/headers";
import { MarketProvider } from "@/lib/market";
import { loadActiveMarkets } from "@/lib/market-server";
import "@/app/globals.css";
import "@/app/template-animate.css";
import "@/app/home-hero.css";

const poppins = Poppins({ subsets: ["latin"], weight: ["400", "500", "600", "700"], display: "swap", variable: "--font-poppins" });

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }): Promise<Metadata> {
  const { locale: localeParam } = await params;
  const locale: Locale = isLocale(localeParam) ? localeParam : "en";
  const messages = getMessages(locale);
  return {
    metadataBase: getSiteUrl(),
    title: { default: "Everything Blossom", template: "%s | Everything Blossom" },
    description: messages.siteDescription,
    alternates: { canonical: `/${locale}`, languages: { en: "/en", fr: "/fr" } },
    openGraph: { siteName: "Everything Blossom", type: "website", url: `/${locale}`, locale: locale === "fr" ? "fr_FR" : "en_US" },
  };
}

export default async function LocaleLayout({
  children,
  params,
}: Readonly<{
  children: ReactNode;
  params: Promise<{ locale: string }>;
}>) {
  const { locale: localeParam } = await params;
  if (!isLocale(localeParam)) notFound();

  const locale: Locale = localeParam;
  const messages = getMessages(locale);
  const cookieStore = await cookies();
  const markets = await loadActiveMarkets(locale);
  const requestedMarketId = cookieStore.get("sales_market")?.value ?? null;
  const initialMarketId = markets.some((market) => market.id === requestedMarketId) ? requestedMarketId : null;

  return (
    <html lang={locale} data-theme-color="blossom-rose" data-scroll-behavior="smooth">
      <body className={poppins.variable}>
        <TemplateMotion />
        <SessionProvider>
          <MarketProvider initialMarketId={initialMarketId} markets={markets}>
          <WishlistProvider>
          <CartProvider locale={locale}>
            <StoreChrome
              header={<SiteHeader locale={locale} />}
              footer={<SiteFooter locale={locale} />}
            >
              {children}
            </StoreChrome>
            <NewsletterModal locale={locale} />
          </CartProvider>
          </WishlistProvider>
          </MarketProvider>
        </SessionProvider>
      </body>
    </html>
  );
}
