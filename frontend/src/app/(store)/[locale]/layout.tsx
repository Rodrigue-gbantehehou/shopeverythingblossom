import type { Metadata } from "next";
import type { ReactNode } from "react";
import { Cormorant } from "next/font/google";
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
import { getPublishedCmsPage } from "@/lib/content";
import "@/app/globals.css";
import "@/app/template-animate.css";
import "@/app/home-hero.css";
import "@/app/design-system.css";

// Headings font (client reference: hairsbydinma.com). Body text stays in Open Sans for readability on small screens.
const cormorant = Cormorant({ subsets: ["latin", "latin-ext"], weight: ["500", "600", "700"], variable: "--font-cormorant", display: "swap" });

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }): Promise<Metadata> {
  const { locale: localeParam } = await params;
  const locale: Locale = isLocale(localeParam) ? localeParam : "en";
  const messages = getMessages(locale);
  return {
    metadataBase: getSiteUrl(),
    title: { default: messages.homeSeoTitle, template: "%s | Blossom Treasure Cosmetics" },
    description: messages.siteDescription,
    openGraph: { title: messages.homeSeoTitle, description: messages.siteDescription, siteName: "Blossom Treasure Cosmetics", type: "website", locale: locale === "fr" ? "fr_FR" : "en_US" },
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
  const contactPage = await getPublishedCmsPage("contact", locale);
  const emailLine = contactPage?.body.split("\n").find((line) => /e-?mail/i.test(line));
  const contactEmail = emailLine?.replace(/^.*?e-?mail\s*:?\s*/i, "").trim() || null;
  const whatsappNumber = contactPage?.body.match(/WhatsApp\s*:?\s*([+\d][\d\s().-]+)/i)?.[1]?.replace(/\D/g, "");
  const whatsappHref = whatsappNumber ? `https://wa.me/${whatsappNumber}` : null;


  return (
    <html lang={locale} className={cormorant.variable} data-theme-color="blossom-burgundy-amber" data-scroll-behavior="smooth">
      <body>
        <TemplateMotion />
        <SessionProvider>
          <WishlistProvider>
          <CartProvider locale={locale}>
            <StoreChrome
              header={<SiteHeader locale={locale} contactEmail={contactEmail} whatsappHref={whatsappHref} />}
              footer={<SiteFooter locale={locale} />}
              whatsappHref={whatsappHref}
              whatsappLabel={messages.whatsappChatLabel}
              locale={locale}
            >
              {children}
            </StoreChrome>
            <NewsletterModal locale={locale} />
          </CartProvider>
          </WishlistProvider>
        </SessionProvider>
      </body>
    </html>
  );
}
