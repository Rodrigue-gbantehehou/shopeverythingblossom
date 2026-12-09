"use client";

import Image from "next/image";
import Link from "next/link";
import type { ReactNode } from "react";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import { LanguageSwitcher } from "@/components/language-switcher";
import styles from "./auth-screen.module.css";

export function AuthScreenShell({
  locale,
  imageAlt,
  visualTitle,
  visualDescription,
  children,
}: {
  locale: Locale;
  imageAlt: string;
  visualTitle: string;
  visualDescription: string;
  children: ReactNode;
}) {
  const messages = getMessages(locale);

  return (
    <main id="main-content" className={styles.page}>
      <section className={styles.visual} aria-label={messages.authEditorialLabel}>
        <Image
          src="/images/campaign/auth-african-skincare.jpg"
          alt={imageAlt}
          fill
          priority
          sizes="(max-width: 800px) 100vw, 52vw"
          className={styles.visualImage}
        />
        <div className={styles.visualCopy}>
          <h2>{visualTitle}</h2>
          <p>{visualDescription}</p>
        </div>
      </section>

      <section className={styles.formPanel}>
        <nav className={styles.topBar} aria-label={messages.authEditorialLabel}>
          <Link className={styles.topBrand} href={`/${locale}`} aria-label={messages.homeLabel}>
            <Image src="/brand/blossom-treasure-cosmetics-20261206.png" alt="" width={689} height={278} />
          </Link>
          <div className={styles.topActions}>
            <LanguageSwitcher locale={locale} />
            <Link className={styles.homeLink} href={`/${locale}`}>{messages.backHome}</Link>
          </div>
        </nav>
        <div className={styles.formContent}>{children}</div>
      </section>
    </main>
  );
}
