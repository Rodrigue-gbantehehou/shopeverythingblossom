import Image from "next/image";
import Link from "next/link";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import { LanguageSwitcher } from "@/components/language-switcher";
import styles from "./site-footer.module.css";
import { CookieSettingsTrigger } from "./cookie-settings-trigger";
import { FooterNewsletterForm } from "./footer-newsletter-form";
import { categoriesWithProducts, getCategories, getProducts, type Category } from "@/lib/catalog";

type FooterLink = { label: string; href: string };

function FooterLinks({ title, links }: { title: string; links: FooterLink[] }) {
  return (
    <section className={styles.linkGroup}>
      <h2 className={styles.footerTitle}>{title}</h2>
      <ul>
        {links.map(({ label, href }) => (
          <li key={href}><Link href={href}><span>{label}</span></Link></li>
        ))}
      </ul>
    </section>
  );
}

export async function SiteFooter({ locale }: { locale: Locale }) {
  const messages = getMessages(locale);
  const localized = (path: string) => `/${locale}${path}`;
  let categories: Category[] = [];
  try {
    const [allCategories, catalogue] = await Promise.all([getCategories(locale, 1, 100), getProducts(locale, 1, 100)]);
    categories = categoriesWithProducts(allCategories.data, catalogue.data);
  } catch {
    // Keep the rest of the footer available if the catalogue API is offline.
  }
  const columns = [
    {
      title: messages.footerExplore,
      links: [
        { label: messages.footerShop, href: localized("/shop") },
        { label: messages.footerCategories, href: localized("/categories") },
        { label: messages.promotionsPage, href: localized("/promotions") },
        { label: messages.wishlistTitle, href: localized("/wishlist") },
      ],
    },
    {
      title: messages.footerCustomerCare,
      links: [
        { label: messages.contactPage, href: localized("/contact") },
        { label: messages.faqPage, href: localized("/faq") },
        { label: messages.shippingPage, href: localized("/shipping") },
        { label: messages.returnsPage, href: localized("/returns") },
      ],
    },
    {
      title: messages.footerYourAccount,
      links: [
        { label: messages.account, href: localized("/account") },
        { label: messages.orderHistory, href: localized("/orders") },
        { label: messages.orderTrackingPage, href: localized("/order-tracking") },
      ],
    },
    {
      title: messages.footerInformation,
      links: [
        { label: messages.aboutPage, href: localized("/about") },
        { label: messages.privacyPage, href: localized("/privacy") },
        { label: messages.termsPage, href: localized("/terms") },
      ],
    },
  ];

  return (
    <footer className={styles.siteFooter}>
      <div className={styles.footerHead}>
        <div className={styles.container}>
          <div className={styles.footerHeadInner}>
            <Link href={localized("")} className={styles.footerWordmark} aria-label={messages.homeLabel}>
              <Image src="/brand/blossom-treasure-cosmetics-20261206.png" alt="" width={689} height={278} />
            </Link>
            <div className={styles.footerActions}>
              <Link href={localized("/contact")} className={styles.outlineButton}>{messages.footerContact}</Link>
              <Link href={localized("/shop")} className={styles.lightButton}>{messages.footerShopNow}</Link>
            </div>
          </div>
        </div>
      </div>

      <div className={styles.footerTop}>
        <div className={styles.container}>
          {categories.length > 0 && <nav className={styles.departmentLinks} aria-label={messages.footerCategories}>
            <h2 className={styles.footerTitle}>{messages.footerCategories}</h2>
            <ul>
              {categories.map((category) => <li key={category.id}>
                <Link href={localized(`/shop?category=${encodeURIComponent(category.id)}`)}>{category.name ?? category.slug}</Link>
              </li>)}
            </ul>
          </nav>}
          <div className={styles.footerColumns}>
            <section className={styles.updatesWidget}>
              <h2 className={styles.footerTitle}>{messages.footerUpdatesTitle}</h2>
              <p>{messages.footerUpdatesDescription}</p>
              <FooterNewsletterForm locale={locale} />
            </section>
            <nav className={styles.linkColumns} aria-label={messages.footerNavigationLabel}>
              {columns.map((column) => <FooterLinks key={column.title} title={column.title} links={column.links} />)}
            </nav>
          </div>
        </div>
      </div>

  

      <div className={styles.footerBottom}>
        <div className={styles.container}>
          <div className={styles.footerBottomInner}>
            <p>© {new Date().getFullYear()} <span translate="no">Blossom Treasure Cosmetics</span>. {messages.footerCopyright}</p>
            <div className={styles.footerUtilityActions}>
              <CookieSettingsTrigger label={messages.cookieSettings} />
              <LanguageSwitcher locale={locale} />
            </div>
          </div>
        </div>
      </div>
    </footer>
  );
}
