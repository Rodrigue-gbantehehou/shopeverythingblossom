import type { Metadata } from "next";
import type { Locale } from "@/lib/i18n";

export function localizedPageMetadata(locale: Locale, path: string, title: string, description: string): Metadata {
  const route = (language: Locale) => `/${language}${path}`;
  return {
    title,
    ...(description ? { description } : {}),
    alternates: {
      canonical: route(locale),
      languages: { en: route("en"), fr: route("fr") },
    },
    openGraph: {
      title,
      ...(description ? { description } : {}),
      type: "website",
      siteName: "Blossom Treasure Cosmetics",
      url: route(locale),
      locale: locale === "fr" ? "fr_FR" : "en_US",
    },
    twitter: { card: "summary", title, ...(description ? { description } : {}) },
  };
}
