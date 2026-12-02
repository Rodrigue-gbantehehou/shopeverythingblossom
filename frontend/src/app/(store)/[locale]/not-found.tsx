"use client";

import Link from "next/link";
import { useParams } from "next/navigation";
import { getMessages, isLocale } from "@/lib/i18n";

export default function LocalizedNotFound() {
  const params = useParams<{ locale: string }>();
  const locale = isLocale(params.locale) ? params.locale : "en";
  const messages = getMessages(locale);
  return <main id="main-content" className="page-shell"><section className="catalogue-message"><p className="eyebrow">404</p><h1>{messages.notFoundTitle}</h1><p>{messages.notFoundDescription}</p><Link className="button button-primary" href={`/${locale}`}>{messages.backHome}</Link></section></main>;
}
