import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { getMessages, isLocale } from "@/lib/i18n";
import styles from "./page.module.css";
import { ContactForm } from "@/components/contact-form";
import { getPublishedCmsPage, getPublishedFaqs } from "@/lib/content";
import { localizedPageMetadata } from "@/lib/seo";

const pageTitles = {
  about: "aboutPage",
  contact: "contactPage",
  faq: "faqPage",
  promotions: "promotionsPage",
  shipping: "shippingPage",
  returns: "returnsPage",
  privacy: "privacyPage",
  terms: "termsPage",
  orders: "orderHistory",
  "order-tracking": "orderTrackingPage",
  register: "registrationPage",
  "forgot-password": "passwordRecoveryPage",
} as const;
type InfoPage = keyof typeof pageTitles;
function isInfoPage(value: string): value is InfoPage { return Object.hasOwn(pageTitles, value); }

export async function generateMetadata({ params }: { params: Promise<{ locale: string; page: string }> }): Promise<Metadata> {
  const { locale, page } = await params;
  if (!isLocale(locale) || !isInfoPage(page)) return { title: "Not found" };
  const cmsPage = ["about", "contact", "shipping", "returns", "privacy", "terms", "promotions"].includes(page)
    ? await getPublishedCmsPage(page, locale)
    : null;
  const publishedFaqs = page === "faq" ? await getPublishedFaqs(locale) : null;
  const messages = getMessages(locale);
  const title = cmsPage?.seoTitle ?? cmsPage?.title ?? messages[pageTitles[page]];
  const fallbackDescription = page === "faq" ? messages.faqSeoDescription : page === "contact" ? messages.contactSeoDescription : page === "about" ? messages.aboutSeoDescription : "";
  const metadata = localizedPageMetadata(locale, `/${page}`, title, cmsPage?.seoDescription || fallbackDescription);
  if (page === "faq" && !publishedFaqs?.length) metadata.robots = { index: false, follow: false };
  else if (!["about", "contact", "faq"].includes(page) && !cmsPage) metadata.robots = { index: false, follow: false };
  else if (["orders", "order-tracking", "register", "forgot-password"].includes(page)) metadata.robots = { index: false, follow: false };
  return metadata;
}

export default async function InformationPage({ params }: { params: Promise<{ locale: string; page: string }> }) {
  const { locale, page } = await params;
  if (!isLocale(locale) || !isInfoPage(page)) notFound();
  const messages = getMessages(locale);
  const cmsPage = ["about", "contact", "shipping", "returns", "privacy", "terms", "promotions"].includes(page)
    ? await getPublishedCmsPage(page, locale)
    : null;
  const faqs = page === "faq" ? await getPublishedFaqs(locale) : [];

  if (page === "contact") {
    const contactLines = (cmsPage?.body ?? "").split("\n");
    const whatsapp = contactLines.find((line) => /whatsapp/i.test(line))?.replace(/^.*?whatsapp\s*:?\s*/i, "").trim();
    const email = contactLines.find((line) => /e-?mail/i.test(line))?.replace(/^.*?e-?mail\s*:?\s*/i, "").trim();
    const whatsappNumber = whatsapp?.replace(/\D/g, "");
    return (
      <main id="main-content" className={styles.contactPage}>
        <section className={styles.contactContent} aria-label={messages.informationSection}>
          <div className={styles.contactLayout}>
            <aside className={styles.contactAside}>
              <p className={styles.contactEyebrow}>{messages.footerContactDetails}</p>
              <h1 id="contact-title">{messages.contactWaysTitle}</h1>
              <p className={styles.contactAsideText}>{messages.contactWaysDescription}</p>
              <div className={styles.contactMethods}>
                {whatsapp && <a className={styles.contactMethod} href={whatsappNumber ? `https://wa.me/${whatsappNumber}` : undefined} target="_blank" rel="noopener noreferrer">
                  <span className={`${styles.methodIcon} ${styles.whatsappIcon}`} aria-hidden="true">W</span>
                  <span><strong>WhatsApp</strong><span>{whatsapp}</span></span><span className={styles.methodAction}>{messages.contactMethodAction}</span>
                </a>}
                {email && <a className={styles.contactMethod} href={`mailto:${email}`}>
                  <span className={styles.methodIcon} aria-hidden="true">@</span>
                  <span><strong>{messages.contactEmailLabel}</strong><span>{email}</span></span><span className={styles.methodAction}>{messages.contactMethodAction}</span>
                </a>}
                {!whatsapp && !email && <p className={styles.contactUnavailable} role="status">{messages.informationNotPublished}</p>}
              </div>
            </aside>
            <section className={styles.formPanel} aria-labelledby="contact-form-title">
              <p className={styles.contactEyebrow}>{messages.contactFormEyebrow}</p>
              <h2 id="contact-form-title">{messages.contactFormHeading}</h2>
              <p className={styles.formIntro}>{messages.contactFormIntro}</p>
              <ContactForm locale={locale} />
            </section>
          </div>
        </section>
      </main>
    );
  }

  if (page === "faq" && faqs.length > 0) return <main id="main-content" className="page-shell"><article className={styles.informationPage}><p className={styles.contactEyebrow}>{messages.informationSection}</p><h1>{messages.faqPage}</h1><div className={styles.faqList}>{faqs.map((faq) => <section className={styles.faqItem} key={faq.id}><h2>{faq.question}</h2><p>{faq.answer}</p></section>)}</div><Link className="button button-primary" href={`/${locale}/shop`}>{messages.backToCollection}</Link></article></main>;

  if (cmsPage && (page === "about" || page === "shipping" || page === "returns" || page === "privacy" || page === "terms" || page === "promotions")) return <main id="main-content" className="page-shell"><article className={styles.informationPage}><p className={styles.contactEyebrow}>{messages.informationSection}</p><h1>{cmsPage.title}</h1>{cmsPage.body.split(/\n\s*\n/).map((paragraph, index) => <p key={index}>{paragraph}</p>)}<Link className="button button-primary" href={`/${locale}/shop`}>{messages.backToCollection}</Link></article></main>;

  return <main id="main-content" className="page-shell"><article className={styles.informationPage}><p className={styles.contactEyebrow}>{messages.informationSection}</p><h1>{messages[pageTitles[page]]}</h1><p role="status">{messages.informationNotPublished}</p><Link className="button button-primary" href={`/${locale}/shop`}>{messages.backToCollection}</Link></article></main>;
}
