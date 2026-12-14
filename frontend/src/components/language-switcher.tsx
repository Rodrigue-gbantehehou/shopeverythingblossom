"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { isLocale, type Locale, getMessages } from "@/lib/i18n";

export function LanguageSwitcher({ locale }: { locale: Locale }) {
  const pathname = usePathname();
  const messages = getMessages(locale);
  const segments = pathname.split("/");
  const currentSegment = segments[1];
  const pathWithoutLocale = isLocale(currentSegment)
    ? `/${segments.slice(2).join("/")}`
    : pathname;

  return (
    <nav className="language-switcher" translate="no" aria-label={messages.languageLabel}>
      <Link
        href={`/en${pathWithoutLocale === "/" ? "" : pathWithoutLocale}`}
        lang="en"
        aria-current={locale === "en" ? "page" : undefined}
        aria-label={messages.languageEnglish}
      >
        EN
      </Link>
      <span aria-hidden="true">/</span>
      <Link
        href={`/fr${pathWithoutLocale === "/" ? "" : pathWithoutLocale}`}
        lang="fr"
        aria-current={locale === "fr" ? "page" : undefined}
        aria-label={messages.languageFrench}
      >
        FR
      </Link>
    </nav>
  );
}
