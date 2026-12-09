import Image from "next/image";
import Link from "next/link";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import { LanguageSwitcher } from "@/components/language-switcher";
import { PrimaryNavigation } from "@/components/primary-navigation";
import { CartPanel } from "@/components/cart-panel";
import { AccountLink } from "@/components/account-link";
import { getCategories, getProducts, type Category, type Product } from "@/lib/catalog";
import styles from "@/components/template-shell.module.css";

export async function SiteHeader({ locale, contactEmail, whatsappHref }: { locale: Locale; contactEmail: string | null; whatsappHref: string | null }) {
  const messages = getMessages(locale);
  let categories: Category[] = [];
  let products: Product[] = [];
  try {
    categories = (await getCategories(locale, 1, 100)).data;
  } catch {
    // Keep the main navigation usable if the catalogue API is temporarily unavailable.
  }
  try {
    products = (await getProducts(locale, 1, 100)).data;
  } catch {
    // The product spotlight is optional; category navigation remains available.
  }
  const spotlightProduct = products.find((product) => product.variants.some((variant) => variant.promotion) && product.images.length > 0)
    ?? products.find((product) => product.featured && product.images.length > 0)
    ?? null;

  return (
    <>
      <a className="skip-link" href="#main-content">
        {messages.skipToContent}
      </a>
      <div className="announcement-bar wow fadeInDown" data-wow-duration="0.8s">{messages.announcement}</div>
      <header className={`site-header template-header ${styles.headerLayout}`}>
        <div className={styles.headerMain}>
          <Link className="wordmark" href={`/${locale}`} aria-label={messages.homeLabel}>
            <Image className={styles.storeLogo} src="/brand/blossom-treasure-cosmetics-20261206.png" alt="" width={689} height={278} priority />
          </Link>
          <form className={styles.headerSearch} action={`/${locale}/shop`} role="search">
            <label className="visually-hidden" htmlFor="store-header-search">{messages.searchProducts}</label>
            <input id="store-header-search" type="search" name="q" placeholder={messages.searchProductsPlaceholder} />
            <button type="submit" aria-label={messages.searchProducts}>
              <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8" /><path d="m16 16 5 5" /></svg>
            </button>
          </form>
          <div className={`header-actions ${styles.headerActions}`}>
            <AccountLink locale={locale} label={messages.account} className={styles.accountAction} />
            <LanguageSwitcher locale={locale} />
            <CartPanel locale={locale} />
          </div>
        </div>
        <div className={styles.headerNav}>
          <PrimaryNavigation locale={locale} contactEmail={contactEmail} whatsappHref={whatsappHref} categories={categories} spotlightProduct={spotlightProduct} />
        </div>
      </header>
    </>
  );
}
