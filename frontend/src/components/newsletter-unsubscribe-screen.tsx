"use client";

import { useEffect, useState } from "react";
import Link from "next/link";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import styles from "./newsletter-unsubscribe.module.css";

type Status = "loading" | "ready" | "missing" | "busy" | "done" | "failed";

export function NewsletterUnsubscribeScreen({ locale }: { locale: Locale }) {
  const messages = getMessages(locale);
  const [token, setToken] = useState<string | null>(null);
  const [status, setStatus] = useState<Status>("loading");

  useEffect(() => {
    const value = new URLSearchParams(window.location.hash.slice(1)).get("token");
    window.history.replaceState(null, "", `${window.location.pathname}${window.location.search}`);
    setToken(value);
    setStatus(value ? "ready" : "missing");
  }, []);

  async function unsubscribe() {
    if (!token || status === "busy") return;
    setStatus("busy");

    try {
      const apiBaseUrl = (process.env.NEXT_PUBLIC_API_BASE_URL ?? process.env.API_BASE_URL ?? "http://localhost:8000").replace(/\/$/, "");
      const response = await fetch(`${apiBaseUrl}/api/v1/newsletter/unsubscribe`, {
        method: "POST",
        headers: { Accept: "application/json", "Content-Type": "application/json" },
        body: JSON.stringify({ token }),
        cache: "no-store",
      });

      if (!response.ok) throw new Error("Newsletter preference request failed.");
      setToken(null);
      setStatus("done");
    } catch {
      setStatus("failed");
    }
  }

  return (
    <main id="main-content" className={styles.page}>
      <section className={styles.panel} aria-labelledby="unsubscribe-title" aria-busy={status === "busy"}>
        <p className={styles.eyebrow}>EVERYTHING BLOSSOM</p>
        <h1 id="unsubscribe-title">{messages.newsletterUnsubscribeTitle}</h1>
        <p className={styles.description}>{messages.newsletterUnsubscribeDescription}</p>

        {status === "loading" && <p className={styles.status} role="status">{messages.loading}</p>}
        {status === "ready" && <button className={styles.action} type="button" onClick={unsubscribe}>{messages.newsletterUnsubscribeAction}</button>}
        {status === "busy" && <p className={styles.status} role="status">{messages.newsletterUnsubscribeWorking}</p>}
        {status === "done" && <p className={styles.status} role="status">{messages.newsletterUnsubscribeSuccess}</p>}
        {status === "missing" && <p className={styles.status} role="status">{messages.newsletterUnsubscribeMissing}</p>}
        {status === "failed" && <>
          <p className={styles.status} role="alert">{messages.newsletterUnsubscribeFailed}</p>
          <button className={styles.action} type="button" onClick={unsubscribe}>{messages.newsletterUnsubscribeAction}</button>
        </>}

        <Link className={styles.homeLink} href={`/${locale}`}>{messages.backHome}</Link>
      </section>
    </main>
  );
}
