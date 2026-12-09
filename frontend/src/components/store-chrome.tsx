"use client";

import type { ReactNode } from "react";
import { usePathname } from "next/navigation";
import styles from "./whatsapp-button.module.css";
import { CookieConsentManager } from "./cookie-consent-manager";
import type { Locale } from "@/lib/i18n";

export function StoreChrome({
  children,
  header,
  footer,
  whatsappHref,
  whatsappLabel,
  locale,
}: {
  children: ReactNode;
  header: ReactNode;
  footer: ReactNode;
  whatsappHref: string | null;
  whatsappLabel: string;
  locale: Locale;
}) {
  const pathname = usePathname();
  const adminPage = /\/admin(?:\/|$)/.test(pathname);
  const compactAuthPage = /\/(?:account\/login|register|forgot-password|reset-password|verify-email)\/?$/.test(pathname);

  return (
    <>
      {!adminPage && !compactAuthPage && header}
      {children}
      {!adminPage && !compactAuthPage && footer}
      {!adminPage && <CookieConsentManager locale={locale} />}
      {!adminPage && whatsappHref && <a className={styles.whatsappButton} href={whatsappHref} target="_blank" rel="noopener noreferrer" aria-label={whatsappLabel} aria-describedby="whatsapp-tooltip">
        <svg viewBox="0 0 32 32" aria-hidden="true" focusable="false"><path fill="currentColor" d="M16.04 3.2A12.7 12.7 0 0 0 5.1 22.35L3.4 28.6l6.4-1.67A12.7 12.7 0 1 0 16.04 3.2Zm0 23.1c-1.96 0-3.9-.52-5.58-1.5l-.4-.24-3.8.99 1.02-3.7-.26-.42a10.4 10.4 0 1 1 9.02 4.87Zm5.7-7.8c-.31-.15-1.85-.91-2.14-1.01-.28-.1-.49-.15-.69.15-.2.3-.8 1.01-.98 1.22-.18.2-.36.23-.67.08-.31-.15-1.3-.48-2.48-1.52-.92-.82-1.54-1.83-1.72-2.14-.18-.3-.02-.47.14-.62.14-.14.31-.36.46-.54.15-.18.2-.31.3-.51.1-.21.05-.39-.03-.54-.08-.15-.7-1.69-.96-2.31-.25-.6-.5-.51-.69-.52l-.59-.01c-.2 0-.54.08-.82.39-.28.3-1.07 1.04-1.07 2.55s1.1 2.96 1.25 3.16c.15.2 2.15 3.28 5.2 4.6.73.31 1.3.5 1.74.64.73.23 1.4.2 1.93.12.59-.09 1.85-.76 2.1-1.49.26-.74.26-1.37.18-1.5-.08-.14-.28-.22-.59-.37Z"/></svg>
        <span id="whatsapp-tooltip" role="tooltip">{whatsappLabel}</span>
      </a>}
    </>
  );
}
