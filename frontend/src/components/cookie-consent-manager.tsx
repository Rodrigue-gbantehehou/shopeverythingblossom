"use client";

import { useEffect, useState } from "react";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import styles from "./cookie-consent-manager.module.css";

type OptionalPreferences = { analytics: boolean; marketing: boolean };
type StoredPreferences = OptionalPreferences & { necessary: true; version: 1; updatedAt: string };
type PanelMode = "notice" | "settings" | null;
const preferenceCookie = "seb_cookie_preferences";

function readPreferences(): StoredPreferences | null {
  const value = document.cookie.split("; ").find((part) => part.startsWith(`${preferenceCookie}=`))?.slice(preferenceCookie.length + 1);
  if (!value) return null;

  try {
    const stored = JSON.parse(decodeURIComponent(value)) as Partial<StoredPreferences>;
    if (stored.version !== 1 || typeof stored.analytics !== "boolean" || typeof stored.marketing !== "boolean") return null;
    return { version: 1, necessary: true, analytics: stored.analytics, marketing: stored.marketing, updatedAt: typeof stored.updatedAt === "string" ? stored.updatedAt : "" };
  } catch {
    return null;
  }
}

function persistPreferences(preferences: OptionalPreferences) {
  const value: StoredPreferences = { version: 1, necessary: true, ...preferences, updatedAt: new Date().toISOString() };
  const secure = window.location.protocol === "https:" ? "; Secure" : "";
  document.cookie = `${preferenceCookie}=${encodeURIComponent(JSON.stringify(value))}; Path=/; Max-Age=15552000; SameSite=Lax${secure}`;
  return value;
}

export function CookieConsentManager({ locale }: { locale: Locale }) {
  const messages = getMessages(locale);
  const [consent, setConsent] = useState<StoredPreferences | null>(null);
  const [mode, setMode] = useState<PanelMode>(null);
  const [optional, setOptional] = useState<OptionalPreferences>({ analytics: false, marketing: false });

  useEffect(() => {
    const saved = readPreferences();
    setConsent(saved);
    setOptional({ analytics: saved?.analytics ?? false, marketing: saved?.marketing ?? false });
    if (!saved) setMode("notice");

    const openSettings = () => {
      const current = readPreferences();
      setOptional({ analytics: current?.analytics ?? false, marketing: current?.marketing ?? false });
      setMode("settings");
    };
    window.addEventListener("seb:open-cookie-settings", openSettings);
    return () => window.removeEventListener("seb:open-cookie-settings", openSettings);
  }, []);

  if (!mode) return null;

  const save = (preferences: OptionalPreferences) => {
    const saved = persistPreferences(preferences);
    setConsent(saved);
    setOptional({ analytics: saved.analytics, marketing: saved.marketing });
    setMode(null);
    window.dispatchEvent(new Event("seb:cookie-preferences-saved"));
  };

  return (
    <section className={styles.panel} aria-label={messages.cookieBannerTitle}>
      <div className={styles.headingRow}>
        <div>
          <p className={styles.eyebrow} translate="no">Blossom Treasure Cosmetics</p>
          <h2>{mode === "notice" ? messages.cookieBannerTitle : messages.cookiePreferencesTitle}</h2>
        </div>
        {mode === "settings" && <button className={styles.close} type="button" onClick={() => setMode(consent ? null : "notice")} aria-label={messages.cookieCloseSettings}>×</button>}
      </div>
      <p className={styles.description}>{messages.cookieBannerDescription}</p>
      {mode === "settings" && (
        <div className={styles.preferences}>
          <div className={styles.preferenceRow}>
            <div><strong>{messages.cookieNecessary}</strong><p>{messages.cookieNecessaryDescription}</p></div>
            <input type="checkbox" checked disabled aria-label={messages.cookieNecessary} />
          </div>
          <label className={styles.preferenceRow}>
            <span><strong>{messages.cookieAnalytics}</strong><span className={styles.detail}>{messages.cookieAnalyticsDescription}</span></span>
            <input type="checkbox" checked={optional.analytics} onChange={(event) => setOptional((current) => ({ ...current, analytics: event.target.checked }))} />
          </label>
          <label className={styles.preferenceRow}>
            <span><strong>{messages.cookieMarketing}</strong><span className={styles.detail}>{messages.cookieMarketingDescription}</span></span>
            <input type="checkbox" checked={optional.marketing} onChange={(event) => setOptional((current) => ({ ...current, marketing: event.target.checked }))} />
          </label>
          <p className={styles.note}>{messages.cookiePreferencesNote}</p>
        </div>
      )}
      <div className={styles.actions}>
        <button className={styles.primary} type="button" onClick={() => save({ analytics: false, marketing: false })}>{messages.cookieRejectOptional}</button>
        {mode === "notice" ? (
          <button className={styles.secondary} type="button" onClick={() => { const current = readPreferences(); setOptional({ analytics: current?.analytics ?? false, marketing: current?.marketing ?? false }); setMode("settings"); }}>{messages.cookieCustomize}</button>
        ) : (
          <button className={styles.secondary} type="button" onClick={() => save(optional)}>{messages.cookieSavePreferences}</button>
        )}
        <button className={styles.primary} type="button" onClick={() => save({ analytics: true, marketing: true })}>{messages.cookieAcceptAll}</button>
      </div>
    </section>
  );
}
