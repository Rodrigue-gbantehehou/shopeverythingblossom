import type { Metadata } from "next";
import Link from "next/link";
import Image from "next/image";
import { notFound } from "next/navigation";
import { getMessages, isLocale } from "@/lib/i18n";
import styles from "./page.module.css";
import { CatalogSources } from "@/components/catalog-sources";
import { getPublishedPage } from "@/lib/catalog";

const pageTitles = {
  about: "aboutPage",
  contact: "contactPage",
  faq: "faqPage",
  shipping: "shippingPage",
  returns: "returnsPage",
  privacy: "privacyPage",
  terms: "termsPage",
  orders: "orderHistory",
  "order-tracking": "orderTrackingPage",
  register: "registrationPage",
  "forgot-password": "passwordRecoveryPage",
  sources: "sourcesPage",
} as const;
type InfoPage = keyof typeof pageTitles;
function isInfoPage(value: string): value is InfoPage { return Object.hasOwn(pageTitles, value); }

export async function generateMetadata({ params }: { params: Promise<{ locale: string; page: string }> }): Promise<Metadata> {
  const { locale, page } = await params;
  if (!isLocale(locale) || !isInfoPage(page)) return { title: "Not found" };
  const cmsPage = page === "about" || page === "contact" ? await getPublishedPage(page, locale) : null;
  return { title: cmsPage?.seoTitle ?? cmsPage?.title ?? getMessages(locale)[pageTitles[page]], description: cmsPage?.seoDescription ?? undefined };
}

export default async function InformationPage({ params }: { params: Promise<{ locale: string; page: string }> }) {
  const { locale, page } = await params;
  if (!isLocale(locale) || !isInfoPage(page)) notFound();
  const messages = getMessages(locale);
  const cmsPage = page === "about" || page === "contact" ? await getPublishedPage(page, locale) : null;

  if (page === "sources") return <CatalogSources locale={locale} />;

  if (page === "contact") {
    const channels = locale === "fr" ? ["WhatsApp", "E-mail"] : ["WhatsApp", "Email"];
    const contactDetails = (cmsPage?.body ?? "").split("\n").filter((line) => /whatsapp|e-mail|email/i.test(line));
    const contactIcons = ["icon-phone", "icon-mail"];
    const contactFormLabels = locale === "fr"
      ? { name: "Votre nom", email: "Votre adresse e-mail", phone: "Numéro de téléphone", message: "Écrivez votre message", send: "Envoyer le message" }
      : { name: "Your Name", email: "Your Email Address", phone: "Phone Number", message: "Write Message", send: "Send Message" };

    return (
      <main id="main-content" className={styles.contactPage}>
        <section
          className={`dz-bnr-inr style-1 overlay-black-middle dz-bnr-inr-md ${styles.banner}`}
          style={{ backgroundImage: "url('/images/campaign/campaign-cosmetics-skin-care.jpg')" }}
          aria-labelledby="contact-title"
        >
          <div className="container">
            <div className={`dz-bnr-inr-entry d-table-cell wow fadeInUp ${styles.bannerContent}`} data-wow-delay="0.2s" data-wow-duration="0.8s">
              <h1 id="contact-title">{cmsPage?.title ?? messages.contactPage}</h1>
              <nav aria-label={messages.informationSection} className="breadcrumb-row wow fadeInUp" data-wow-delay="0.4s" data-wow-duration="0.8s">
                <ol className="breadcrumb">
                  <li className="breadcrumb-item"><Link href={`/${locale}`}>{messages.backHome}</Link></li>
                  <li className="breadcrumb-item" aria-current="page">{messages.contactPage}</li>
                </ol>
              </nav>
            </div>
          </div>
          <span className="blur1" aria-hidden="true" />
          <div className="elip" aria-hidden="true">
            <Image src="/images/campaign/campaign-cosmetics-skin-care.jpg" alt="" fill sizes="65px" />
          </div>
          <span className="item1" aria-hidden="true">
            <svg viewBox="0 0 61 61" fill="none"><path d="M30.5 0L34.4251 26.5749L61 30.5L34.4251 34.4251L30.5 61L26.5749 34.4251L0 30.5L26.5749 26.5749L30.5 0Z" fill="var(--bs-primary)" /></svg>
          </span>
          <span className="item2" aria-hidden="true">
            <svg viewBox="0 0 30 30" fill="none"><path d="M15 0L16.9304 13.0696L30 15L16.9304 16.9304L15 30L13.0696 16.9304L0 15L13.0696 13.0696L15 0Z" fill="var(--bs-primary)" /></svg>
          </span>
        </section>

        <section className={`content-inner bg-light ${styles.contactInfo}`} aria-label={messages.informationSection}>
          <div className="container">
            <div className={`row ${styles.infoGrid}`}>
              {channels.map((channel, index) => (
              <div key={channel} className={`col-xl-3 col-sm-6 m-b30 wow fadeInUp ${styles.infoColumn}`} data-wow-delay={`${0.2 + index * 0.2}s`} data-wow-duration="0.8s">
                  <article className={`icon-bx-wraper style-2 bg-white box-hover ${index === 2 ? "active" : ""} ${styles.infoCard}`}>
                    <div className="icon-bx bg-secondary">
                      <span className="icon-cell"><i className={`feather ${contactIcons[index]}`} aria-hidden="true" /></span>
                    </div>
                    <div className="icon-content">
                      <h2 className="dz-title fw-semibold">{channel}</h2>
                      <p>{contactDetails[index] ?? messages.informationNotPublished}</p>
                    </div>
                  </article>
                </div>
              ))}
            </div>
          </div>
        </section>

       

        <section className={`content-inner content-wrapper style-7bg-light bg-light overflow-hidden ${styles.lowerSection}`}>
          <div className="container">
            <div className={`row align-items-end justify-content-center ${styles.lowerRow}`}>
              <div className={`col-xl-5 col-lg-6 m-b30 wow fadeInUp ${styles.formColumn}`} data-wow-delay="0.2s" data-wow-duration="0.8s">
                <div className="content-info">
                  <div className={`form-wrapper style-1 bg-white ${styles.formWrapper}`}>
                    <div className="form-body">
                      <div className="section-head style-1 mb-3">
                        <h2 className="title fw-semibold m-b0">{messages.contactPage}</h2>
                        <p id="contact-form-status" className="m-b0" role="status">{messages.informationNotPublished}</p>
                      </div>
                      <fieldset className={styles.contactFieldset} disabled aria-label={messages.contactPage} aria-describedby="contact-form-status">
                        <legend className={styles.visuallyHidden}>{messages.contactPage}</legend>
                        <div className={styles.formField}>
                          <label htmlFor="contact-name">{contactFormLabels.name}</label>
                          <div className="floating-underline underline-1 input-icon-left">
                            <span className="input-group-text"><i className="feather icon-user" aria-hidden="true" /></span>
                            <input id="contact-name" name="dzName" type="text" className="form-control" placeholder={contactFormLabels.name} autoComplete="name" />
                          </div>
                        </div>
                        <div className={styles.formField}>
                          <label htmlFor="contact-email">{contactFormLabels.email}</label>
                          <div className="floating-underline underline-1 input-icon-left">
                            <span className="input-group-text"><i className="feather icon-mail" aria-hidden="true" /></span>
                            <input id="contact-email" name="dzEmail" type="email" className="form-control" placeholder={contactFormLabels.email} autoComplete="email" />
                          </div>
                        </div>
                        <div className={styles.formField}>
                          <label htmlFor="contact-phone">{contactFormLabels.phone}</label>
                          <div className="floating-underline underline-1 input-icon-left">
                            <span className="input-group-text"><i className="feather icon-phone" aria-hidden="true" /></span>
                            <input id="contact-phone" name="dzPhoneNumber" type="tel" className="form-control" placeholder={contactFormLabels.phone} autoComplete="tel" />
                          </div>
                        </div>
                        <div className={styles.formField}>
                          <label htmlFor="contact-message">{contactFormLabels.message}</label>
                          <div className="floating-underline underline-1">
                            <textarea id="contact-message" name="dzMessage" className="form-control" rows={5} placeholder={contactFormLabels.message} />
                          </div>
                        </div>
                        <button type="button" className={styles.disabledSubmit} disabled>{contactFormLabels.send}</button>
                      </fieldset>
                    </div>
                  </div>
                </div>
              </div>
              <div className={`col-xl-7 col-lg-6 pe-xl-5 wow fadeInUp ${styles.imageColumn}`} data-wow-delay="0.4s" data-wow-duration="0.8s">
                <div className="content-media">
                  <div className="dz-media">
                    <Image src="/images/campaign/campaign-cosmetics-skin-care.jpg" alt="" fill sizes="(max-width: 991px) 100vw, 55vw" className={styles.lowerImage} />
                  </div>
                </div>
              </div>
            </div>
          </div>
        </section>
      </main>
    );
  }

  if (page === "about" && cmsPage) return <main id="main-content" className="page-shell"><article className="information-page"><p className="eyebrow">{messages.informationSection}</p><h1>{cmsPage.title}</h1>{cmsPage.body.split(/\n\s*\n/).map((paragraph, index) => <p key={index}>{paragraph}</p>)}<Link className="button button-primary" href={`/${locale}/shop`}>{messages.backToCollection}</Link></article></main>;

  return <main id="main-content" className="page-shell"><article className="information-page"><p className="eyebrow">{messages.informationSection}</p><h1>{messages[pageTitles[page]]}</h1><p role="status">{messages.informationNotPublished}</p><Link className="button button-primary" href={`/${locale}/shop`}>{messages.backToCollection}</Link></article></main>;
}
