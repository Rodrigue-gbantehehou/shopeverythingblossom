import Image from "next/image";
import Link from "next/link";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import { LanguageSwitcher } from "@/components/language-switcher";
import { PrimaryNavigation } from "@/components/primary-navigation";
import { CartPanel } from "@/components/cart-panel";
import { AccountLink } from "@/components/account-link";
import { HeaderSearch } from "@/components/header-search";
import styles from "@/components/template-shell.module.css";

export async function SiteHeader({ locale }: { locale: Locale }) {
  const messages = getMessages(locale);

  return (
    <>
      <a className="skip-link" href="#main-content">
        {messages.skipToContent}
      </a>
      <header className={`site-header template-header ${styles.headerLayout}`}>
        <div className="announcement-bar">
          <div className="announcement-track">
            <span className="announcement-copy">{messages.announcement}</span>
            <span className="announcement-copy" aria-hidden="true">{messages.announcement}</span>
          </div>
        </div>
        <div className={styles.headerMain}>
          <Link className="wordmark" href={`/${locale}`} aria-label={messages.homeLabel}>
            <Image className={styles.storeLogo} src="/brand/blossom-treasure-cosmetics-20261206.png" alt="" width={689} height={278} priority />
          </Link>
          <div className={`header-actions ${styles.headerActions}`}>
            <HeaderSearch action={`/${locale}/shop`} label={messages.searchProducts} placeholder={messages.searchProductsPlaceholder} closeLabel={messages.closeSearch} />
            <AccountLink locale={locale} label={messages.account} className={styles.accountAction} />
            <LanguageSwitcher locale={locale} />
            <CartPanel locale={locale} />
          </div>
        </div>
        <div className={styles.headerNav}>
          <PrimaryNavigation locale={locale} />
        </div>
      </header>
    </>
  );
}
