import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { getMessages, isLocale } from "@/lib/i18n";
import styles from "./page.module.css";
import { ContactForm } from "@/components/contact-form";
import { getPublishedCmsPage, getPublishedFaqs } from "@/lib/content";
import { localizedPageMetadata, privatePageMetadata } from "@/lib/seo";

const pageTitles = {
  about: "aboutPage",
  contact: "contactPage",
  faq: "faqPage",
  promotions: "promotionsPage",
  shipping: "shippingPage",
  returns: "returnsPage",
  privacy: "privacyPage",
  terms: "termsPage",
  legal: "legalPage",
} as const;
type InfoPage = keyof typeof pageTitles;
/** Pages that show the date of their last update. */
const datedPages: InfoPage[] = ["shipping", "returns", "privacy", "terms", "legal"];
function isInfoPage(value: string): value is InfoPage { return Object.hasOwn(pageTitles, value); }

/** Plain text from the admin: "## " starts a heading and lines starting with "- " form a list. */
function CmsBody({ body }: { body: string }) {
  return body.trim().split(/\r?\n\s*\n/).map((block, index) => {
    const lines = block.trim().split(/\r?\n/);
    if (lines.length === 1 && lines[0].startsWith("## ")) return <h2 key={index}>{lines[0].slice(3)}</h2>;
    if (lines.every((line) => line.startsWith("- "))) return <ul key={index}>{lines.map((line, item) => <li key={item}>{line.slice(2)}</li>)}</ul>;
    return <p key={index}>{block}</p>;
  });
}

export async function generateMetadata({ params }: { params: Promise<{ locale: string; page: string }> }): Promise<Metadata> {
  const { locale, page } = await params;
  if (!isLocale(locale)) return {};
  if (!isInfoPage(page)) return privatePageMetadata(getMessages(locale).notFoundTitle.replace(/\.$/, ""));
  const cmsPage = ["about", "contact", "shipping", "returns", "privacy", "terms", "legal", "promotions"].includes(page)
    ? await getPublishedCmsPage(page, locale)
    : null;
  const publishedFaqs = page === "faq" ? await getPublishedFaqs(locale) : null;
  const messages = getMessages(locale);
  const title = cmsPage?.seoTitle ?? cmsPage?.title ?? messages[pageTitles[page]];
  const fallbackDescription = page === "faq" ? messages.faqSeoDescription : page === "contact" ? messages.contactSeoDescription : page === "about" ? messages.aboutSeoDescription : "";
  const metadata = localizedPageMetadata(locale, `/${page}`, title, cmsPage?.seoDescription || fallbackDescription);
  if (page === "faq" && !publishedFaqs?.length) metadata.robots = { index: false, follow: false };
  else if (!["about", "contact", "faq"].includes(page) && !cmsPage) metadata.robots = { index: false, follow: false };
  return metadata;
}

export default async function InformationPage({ params }: { params: Promise<{ locale: string; page: string }> }) {
  const { locale, page } = await params;
  if (!isLocale(locale) || !isInfoPage(page)) notFound();
  const messages = getMessages(locale);
  const cmsPage = ["about", "contact", "shipping", "returns", "privacy", "terms", "legal", "promotions"].includes(page)
    ? await getPublishedCmsPage(page, locale)
    : null;
  const faqs = page === "faq" ? await getPublishedFaqs(locale) : [];
  const faqContact = page === "faq" ? await getPublishedCmsPage("contact", locale).catch(() => null) : null;
  const faqWhatsapp = faqContact?.body.match(/WhatsApp\s*:?\s*([+\d][\d\s().-]+)/i)?.[1]?.replace(/\D/g, "");
  const aboutContact = page === "about" ? await getPublishedCmsPage("contact", locale).catch(() => null) : null;
  const aboutWhatsapp = aboutContact?.body.match(/WhatsApp\s*:?\s*([+\d][\d\s().-]+)/i)?.[1]?.replace(/\D/g, "");
  const aboutEmail = aboutContact?.body.match(/e-?mail\s*:?\s*([^\s]+@[^\s]+)/i)?.[1];

  const intro = (title: string, description?: string) => (
    <header className="ds-page-intro">
      <nav aria-label={messages.navigationLabel}>
        <ol className="ds-breadcrumb">
          <li><Link href={`/${locale}`}>{messages.breadcrumbHome}</Link></li>
          <li aria-current="page">{title}</li>
        </ol>
      </nav>
      <h1>{title}</h1>
      {description && <p>{description}</p>}
    </header>
  );

  if (page === "contact") {
    const contactLines = (cmsPage?.body ?? "").split("\n");
    const whatsapp = contactLines.find((line) => /whatsapp/i.test(line))?.replace(/^.*?whatsapp\s*:?\s*/i, "").trim();
    const email = contactLines.find((line) => /e-?mail/i.test(line))?.replace(/^.*?e-?mail\s*:?\s*/i, "").trim();
    const whatsappNumber = whatsapp?.replace(/\D/g, "");
    return (
      <main id="main-content" className={`ds-page ${styles.infoShell}`}>
        {intro(messages.contactPage, messages.contactIntro)}
        <div className={styles.contactLayout}>
          <section className={styles.contactMethods} aria-labelledby="contact-ways-title">
            <h2 id="contact-ways-title" className={styles.panelTitle}>{messages.contactWaysTitle}</h2>
            <p className={styles.panelText}>{messages.contactWaysDescription}</p>
            {whatsapp && <a className={styles.contactMethod} href={whatsappNumber ? `https://wa.me/${whatsappNumber}` : undefined} target="_blank" rel="noopener noreferrer">
              <span className={styles.methodIcon} aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M20.5 11.6a8.5 8.5 0 0 1-12.6 7.5L3.5 20.5l1.4-4.2a8.5 8.5 0 1 1 15.6-4.7Z"/><path d="M9 8.6c.2 2.9 2.6 5.3 5.5 5.6l1-1.3-1.8-.9-.8.8a4 4 0 0 1-2.2-2.2l.8-.8-.9-1.8Z"/></svg></span>
              <span className={styles.methodText}><strong>WhatsApp</strong><span>{whatsapp}</span></span>
              <span className={styles.methodArrow} aria-hidden="true">→</span>
            </a>}
            {email && <a className={styles.contactMethod} href={`mailto:${email}`}>
              <span className={styles.methodIcon} aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="1"/><path d="m3.5 6 8.5 7 8.5-7"/></svg></span>
              <span className={styles.methodText}><strong>{messages.contactEmailLabel}</strong><span>{email}</span></span>
              <span className={styles.methodArrow} aria-hidden="true">→</span>
            </a>}
            <div className={styles.contactMethod}>
              <span className={styles.methodIcon} aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11Z"/><circle cx="12" cy="10" r="2.3"/></svg></span>
              <span className={styles.methodText}><strong>{messages.contactLocationLabel}</strong><span>{messages.contactLocationValue}</span></span>
              <span className={styles.methodArrow} aria-hidden="true" />
            </div>
            {!whatsapp && !email && <p className={styles.contactUnavailable} role="status">{messages.informationNotPublished}</p>}
          </section>
          <section className={styles.formPanel} aria-labelledby="contact-form-title">
            <h2 id="contact-form-title" className="ds-h2">{messages.contactFormHeading}</h2>
            <p className={styles.formIntro}>{messages.contactFormIntro}</p>
            <ContactForm locale={locale} />
          </section>
        </div>
      </main>
    );
  }

  const backLink = <Link className="button button-outline" href={`/${locale}/shop`}>{messages.backToCollection}</Link>;

  if (page === "about" && cmsPage) {
    const paragraphs = cmsPage.body.split(/\n\s*\n/).map((paragraph) => paragraph.trim()).filter(Boolean);
    return <main id="main-content" className={`ds-page ${styles.infoShell}`}>
      <header className="ds-page-intro">
        <nav aria-label={messages.navigationLabel}>
          <ol className="ds-breadcrumb">
            <li><Link href={`/${locale}`}>{messages.breadcrumbHome}</Link></li>
            <li aria-current="page">{cmsPage.title}</li>
          </ol>
        </nav>
      </header>
      <section className={`home-faq-section ${styles.aboutSection}`} aria-labelledby="about-page-title">
        <div className={`home-faq-section-inner ${styles.aboutColumns}`}>
          <div className={styles.aboutIntro}>
            <p className="eyebrow">{messages.contactLocationValue}</p>
            <h1 id="about-page-title">{cmsPage.title}</h1>
            {paragraphs[0] && <p className={styles.aboutLead}>{paragraphs[0]}</p>}
            <div className="home-faq-help">
              <p className="home-faq-help-title">{messages.contactWaysTitle}</p>
              <p>{messages.contactWaysDescription}</p>
              <div className="home-faq-help-actions">
                {aboutWhatsapp && <a className="button button-primary" href={`https://wa.me/${aboutWhatsapp}`} target="_blank" rel="noopener noreferrer">{messages.whatsappChatLabel}</a>}
                {aboutEmail && <a className="text-link" href={`mailto:${aboutEmail}`}>{messages.contactEmailLabel}</a>}
              </div>
            </div>
          </div>
          <div className={styles.aboutDetails}>
            {paragraphs.slice(1).map((paragraph, index) => <article className={styles.aboutDetail} key={index}>
              <span aria-hidden="true">{String(index + 1).padStart(2, "0")}</span>
              <p>{paragraph}</p>
            </article>)}
          </div>
        </div>
      </section>
    </main>;
  }

  if (page === "faq" && faqs.length > 0) return <main id="main-content" className={`ds-page ${styles.infoShell}`}>
    <header className="ds-page-intro">
      <nav aria-label={messages.navigationLabel}>
        <ol className="ds-breadcrumb">
          <li><Link href={`/${locale}`}>{messages.breadcrumbHome}</Link></li>
          <li aria-current="page">{messages.faqPage}</li>
        </ol>
      </nav>
    </header>
    <section className="home-faq-section" aria-labelledby="faq-page-title">
      <div className="home-faq-section-inner home-faq-columns">
        <div className="home-faq-intro">
          <p className="eyebrow">{messages.homeFaqEyebrow}</p>
          <h1 id="faq-page-title">{messages.homeFaqTitle}</h1>
          <p className="section-description">{messages.homeFaqDescription}</p>
          <div className="home-faq-help">
            <p className="home-faq-help-title">{messages.homeFaqHelpTitle}</p>
            <p>{messages.homeFaqHelpText}</p>
            <div className="home-faq-help-actions">
              {faqWhatsapp && <a className="button button-primary" href={`https://wa.me/${faqWhatsapp}`} target="_blank" rel="noopener noreferrer">{messages.whatsappChatLabel}</a>}
              <Link className="text-link" href={`/${locale}/contact`}>{messages.contactPage}</Link>
            </div>
          </div>
        </div>
        <div className="home-faq-list">
          {faqs.map((faq, index) => <details className="home-faq-item" name="faq-page" open={index === 0} key={faq.id}>
            <summary>{faq.question}</summary>
            <p>{faq.answer}</p>
          </details>)}
        </div>
      </div>
    </section>
  </main>;

  const lastUpdated = cmsPage?.updatedAt && datedPages.includes(page)
    ? messages.lastUpdatedOn.replace("{date}", new Intl.DateTimeFormat(locale, { dateStyle: "long", timeZone: "Africa/Porto-Novo" }).format(new Date(cmsPage.updatedAt)))
    : undefined;

  if (cmsPage && (page === "about" || page === "shipping" || page === "returns" || page === "privacy" || page === "terms" || page === "legal" || page === "promotions")) return <main id="main-content" className={`ds-page ${styles.infoShell}`}>{intro(cmsPage.title, lastUpdated)}<article className={styles.prose}><CmsBody body={cmsPage.body} /></article>{backLink}</main>;

  return <main id="main-content" className={`ds-page ${styles.infoShell}`}>{intro(messages[pageTitles[page]])}<p className={styles.prose} role="status">{messages.informationNotPublished}</p>{backLink}</main>;
}
