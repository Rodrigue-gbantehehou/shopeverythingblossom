import Link from "next/link";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import { LanguageSwitcher } from "@/components/language-switcher";
import { PrimaryNavigation } from "@/components/primary-navigation";
import { CartPanel } from "@/components/cart-panel";
import { MarketSelector } from "@/components/market-selector";
import styles from "@/components/template-shell.module.css";

export function SiteHeader({ locale, contactEmail, whatsappHref }: { locale: Locale; contactEmail: string | null; whatsappHref: string | null }) {
  const messages = getMessages(locale);

  return (
    <>
      <a className="skip-link" href="#main-content">
        {messages.skipToContent}
      </a>
      <div className="announcement-bar wow fadeInDown" data-wow-duration="0.8s">{messages.announcement}</div>
      <header className={`site-header template-header ${styles.headerLayout}`}>
        <div className={styles.headerMain}>
          <Link className="wordmark" href={`/${locale}`} aria-label={messages.homeLabel}>
            <span>EVERYTHING<br />BLOSSOM</span>
          </Link>
          <form className={styles.headerSearch} action={`/${locale}/shop`} role="search">
            <label className="visually-hidden" htmlFor="store-header-search">{messages.searchProducts}</label>
            <input id="store-header-search" type="search" name="q" placeholder={messages.searchProductsPlaceholder} />
            <button type="submit" aria-label={messages.searchProducts}>
              <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8" /><path d="m16 16 5 5" /></svg>
            </button>
          </form>
          <div className={`header-actions ${styles.headerActions}`}>
            <MarketSelector locale={locale} />
            <Link className={styles.accountAction} href={`/${locale}/account`} aria-label={messages.account}>
              <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.4" /><path d="M5.5 20c.5-3.5 3-5.5 6.5-5.5s6 2 6.5 5.5" /></svg>
            </Link>
            <LanguageSwitcher locale={locale} />
            <CartPanel locale={locale} />
          </div>
        </div>
        <div className={styles.headerNav}>
          <PrimaryNavigation locale={locale} contactEmail={contactEmail} whatsappHref={whatsappHref} />
        </div>
      </header>
    </>
  );
}
