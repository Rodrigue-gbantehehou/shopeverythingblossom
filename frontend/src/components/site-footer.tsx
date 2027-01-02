import Image from "next/image";
import Link from "next/link";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import { LanguageSwitcher } from "@/components/language-switcher";
import { getPublishedCmsPage, getPublishedFaqs } from "@/lib/content";
import styles from "./site-footer.module.css";
import { CookieSettingsTrigger } from "./cookie-settings-trigger";
import { FooterNewsletterForm } from "./footer-newsletter-form";

type FooterLink = { label: string; href: string };

function FooterLinks({ title, links }: { title: string; links: FooterLink[] }) {
  return (
    <section className={styles.linkGroup}>
      <h2 className={styles.footerTitle}>{title}</h2>
      <ul>
        {links.map(({ label, href }) => <li key={href}><Link href={href}>{label}</Link></li>)}
      </ul>
    </section>
  );
}

/*
 * Footer: brand + contact | link columns | newsletter, then a slim bottom bar.
 * Links to CMS pages and the FAQ only appear once they are published in the admin.
 */
export async function SiteFooter({ locale }: { locale: Locale }) {
  const messages = getMessages(locale);
  const localized = (path: string) => `/${locale}${path}`;

  const [contact, about, shipping, returns, privacy, terms, legal, promotions, faqs] = await Promise.all([
    getPublishedCmsPage("contact", locale),
    ...(["about", "shipping", "returns", "privacy", "terms", "legal", "promotions"] as const).map((key) => getPublishedCmsPage(key, locale)),
    getPublishedFaqs(locale),
  ]) as [Awaited<ReturnType<typeof getPublishedCmsPage>>, unknown, unknown, unknown, unknown, unknown, unknown, unknown, unknown[]];

  const contactLines = (contact?.body ?? "").split("\n");
  const email = contactLines.find((line) => /e-?mail/i.test(line))?.replace(/^.*?e-?mail\s*:?\s*/i, "").trim() || null;
  const whatsapp = contact?.body.match(/WhatsApp\s*:?\s*([+\d][\d\s().-]+)/i)?.[1]?.trim() ?? null;
  const whatsappDigits = whatsapp?.replace(/\D/g, "");

  const keep = (links: (FooterLink | false)[]) => links.filter((link): link is FooterLink => Boolean(link));
  const columns = [
    { title: messages.footerShopTitle, links: keep([
      { label: messages.footerShop, href: localized("/shop") },
      { label: messages.footerCategories, href: localized("/categories") },
      Boolean(promotions) && { label: messages.promotionsPage, href: localized("/promotions") },
      { label: messages.wishlistTitle, href: localized("/wishlist") },
    ]) },
    { title: messages.footerHelpTitle, links: keep([
      { label: messages.contactPage, href: localized("/contact") },
      faqs.length > 0 && { label: messages.faqPage, href: localized("/faq") },
      Boolean(shipping) && { label: messages.shippingPage, href: localized("/shipping") },
      Boolean(returns) && { label: messages.returnsPage, href: localized("/returns") },
      { label: messages.account, href: localized("/account") },
    ]) },
    { title: messages.footerAboutTitle, links: keep([
      Boolean(about) && { label: messages.aboutPage, href: localized("/about") },
      Boolean(privacy) && { label: messages.privacyPage, href: localized("/privacy") },
      Boolean(terms) && { label: messages.termsPage, href: localized("/terms") },
      Boolean(legal) && { label: messages.legalPage, href: localized("/legal") },
    ]) },
  ].filter((column) => column.links.length > 0);

  return (
    <footer className={styles.siteFooter}>
      <div className={styles.container}>
        <div className={styles.footerMain}>
          <section className={styles.brand} aria-label="Blossom Treasure Cosmetics">
            <Link href={localized("")} className={styles.logo} aria-label={messages.homeLabel}>
              <Image src="/brand/blossom-treasure-cosmetics-20261206.png" alt="" width={689} height={278} />
            </Link>
            <p className={styles.tagline}>{messages.footerTagline}</p>
            <ul className={styles.contactList}>
              {whatsapp && whatsappDigits && <li><a href={`https://wa.me/${whatsappDigits}`} target="_blank" rel="noopener noreferrer">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.5 11.6a8.5 8.5 0 0 1-12.6 7.5L3.5 20.5l1.4-4.2a8.5 8.5 0 1 1 15.6-4.7Z"/><path d="M9 8.6c.2 2.9 2.6 5.3 5.5 5.6l1-1.3-1.8-.9-.8.8a4 4 0 0 1-2.2-2.2l.8-.8-.9-1.8Z"/></svg>
                <span>{whatsapp}</span></a></li>}
              {email && <li><a href={`mailto:${email}`}>
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="1"/><path d="m3.5 6 8.5 7 8.5-7"/></svg>
                <span>{email}</span></a></li>}
              <li><span className={styles.contactStatic}>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11Z"/><circle cx="12" cy="10" r="2.3"/></svg>
                <span>{messages.contactLocationValue}</span></span></li>
            </ul>
          </section>

          <nav className={styles.linkColumns} aria-label={messages.footerNavigationLabel}>
            {columns.map((column) => <FooterLinks key={column.title} title={column.title} links={column.links} />)}
          </nav>

          <section className={styles.updatesWidget}>
            <h2 className={styles.footerTitle}>{messages.footerUpdatesTitle}</h2>
            <p>{messages.footerUpdatesDescription}</p>
            <FooterNewsletterForm locale={locale} />
          </section>
        </div>

        <div className={styles.footerBottom}>
          <p>© {new Date().getFullYear()} <span translate="no">Blossom Treasure Cosmetics</span>. {messages.footerCopyright}</p>
          <div className={styles.footerUtilityActions}>
            <CookieSettingsTrigger label={messages.cookieSettings} />
            <LanguageSwitcher locale={locale} />
          </div>
        </div>
      </div>
    </footer>
  );
}
