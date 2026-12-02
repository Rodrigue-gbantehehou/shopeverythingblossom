import Link from "next/link";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import { LanguageSwitcher } from "@/components/language-switcher";
import { PrimaryNavigation } from "@/components/primary-navigation";
import { CartPanel } from "@/components/cart-panel";
import styles from "@/components/template-shell.module.css";

export function SiteHeader({ locale }: { locale: Locale }) {
  const messages = getMessages(locale);

  return (
    <>
      <a className="skip-link" href="#main-content">
        {messages.skipToContent}
      </a>
      <div className="announcement-bar wow fadeInDown" data-wow-duration="0.8s">{messages.announcement}</div>
      <header className={`site-header template-header ${styles.headerLayout}`}>
        <Link className="wordmark wow fadeInDown" data-wow-delay="0.2s" data-wow-duration="0.8s" href={`/${locale}`} aria-label={messages.homeLabel}>
          <span>EVERYTHING<br />BLOSSOM</span>
        </Link>
        <PrimaryNavigation locale={locale} />
        <div className="header-actions wow fadeInDown" data-wow-delay="0.4s" data-wow-duration="0.8s">
          <CartPanel locale={locale} />
          <LanguageSwitcher locale={locale} />
        </div>
      </header>
    </>
  );
}
