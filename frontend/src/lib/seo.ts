import type { Metadata } from "next";
import type { Locale } from "@/lib/i18n";

export const SITE_NAME = "Blossom Treasure Cosmetics";
/** Google cuts titles at about 60 to 65 characters. */
const MAX_TITLE_LENGTH = 65;

/** The shop name is added to a title only when it is not there yet and still fits. */
export function pageTitle(title: string): Metadata["title"] {
  return title.includes(SITE_NAME) || title.length + SITE_NAME.length + 3 > MAX_TITLE_LENGTH ? { absolute: title } : title;
}

/** English is the default language of the shop. */
export function languageAlternates(route: (language: Locale) => string) {
  return { en: route("en"), fr: route("fr"), "x-default": route("en") };
}

/** Picture shown when a page without its own photo is shared: see scripts/make-share-image.mjs. */
export const SHARE_IMAGE = { url: "/brand/share-1200x630.jpg", width: 1200, height: 630, alt: SITE_NAME };

export function privatePageMetadata(title: string): Metadata {
  return { title, robots: { index: false, follow: false } };
}

export function localizedPageMetadata(locale: Locale, path: string, title: string, description: string): Metadata {
  const route = (language: Locale) => `/${language}${path}`;
  return {
    title: pageTitle(title),
    ...(description ? { description } : {}),
    alternates: {
      canonical: route(locale),
      languages: languageAlternates(route),
    },
    openGraph: {
      title,
      ...(description ? { description } : {}),
      type: "website",
      siteName: SITE_NAME,
      url: route(locale),
      locale: locale === "fr" ? "fr_FR" : "en_US",
      images: [SHARE_IMAGE],
    },
    twitter: { card: "summary_large_image", title, ...(description ? { description } : {}), images: [SHARE_IMAGE.url] },
  };
}

export function breadcrumbList(items: { name: string; url: string }[]) {
  return {
    "@context": "https://schema.org",
    "@type": "BreadcrumbList",
    itemListElement: items.map((item, index) => ({ "@type": "ListItem", position: index + 1, name: item.name, item: item.url })),
  };
}

/** Only what the site itself shows: no address, phone number or registration is stated here. */
export function organization(siteUrl: URL) {
  return {
    "@context": "https://schema.org",
    "@type": "Organization",
    name: SITE_NAME,
    url: siteUrl.toString(),
    logo: new URL("/brand/blossom-treasure-cosmetics-20261206.png", siteUrl).toString(),
  };
}
