"use client";

import { useParams } from "next/navigation";
import { getMessages, isLocale } from "@/lib/i18n";

export default function LocalizedLoading() {
  const params = useParams<{ locale: string }>();
  const locale = isLocale(params.locale) ? params.locale : "en";
  return <main id="main-content" className="page-shell" aria-busy="true"><p role="status">{getMessages(locale).loading}</p></main>;
}
