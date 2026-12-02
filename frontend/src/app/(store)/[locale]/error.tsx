"use client";

import Link from "next/link";
import { useEffect } from "react";
import { useParams } from "next/navigation";
import { getMessages, isLocale } from "@/lib/i18n";

export default function LocalizedError({ error, reset }: { error: Error & { digest?: string }; reset: () => void }) {
  const params = useParams<{ locale: string }>();
  const locale = isLocale(params.locale) ? params.locale : "en";
  const messages = getMessages(locale);
  useEffect(() => { console.error(error); }, [error]);
  return <main id="main-content" className="page-shell"><section className="catalogue-message"><h1>{messages.errorTitle}</h1><p>{messages.errorDescription}</p><div className="inline-actions"><button className="button button-primary" type="button" onClick={() => reset()}>{messages.retry}</button><Link className="text-link" href={`/${locale}`}>{messages.backHome}</Link></div></section></main>;
}
