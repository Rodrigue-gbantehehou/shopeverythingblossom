"use client";

import { useState, type FormEvent } from "react";
import { getMessages, type Locale } from "@/lib/i18n";
import styles from "./site-footer.module.css";

/** Footer newsletter signup: same API as the welcome pop-up, with explicit consent text under the field. */
export function FooterNewsletterForm({ locale }: { locale: Locale }) {
  const messages = getMessages(locale);
  const [status, setStatus] = useState("");
  const [isSubmitting, setIsSubmitting] = useState(false);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (isSubmitting) return;
    const form = event.currentTarget;
    const email = String(new FormData(form).get("email") ?? "");
    setIsSubmitting(true);
    setStatus("");
    try {
      const apiBaseUrl = (process.env.NEXT_PUBLIC_API_BASE_URL ?? process.env.API_BASE_URL ?? "http://localhost:8000").replace(/\/$/, "");
      const response = await fetch(`${apiBaseUrl}/api/v1/newsletter/subscriptions?lang=${locale}`, {
        method: "POST",
        headers: { Accept: "application/json", "Content-Type": "application/json", "Accept-Language": locale },
        body: JSON.stringify({ email, consent: true }),
        cache: "no-store",
      });
      if (response.status === 429) setStatus(messages.newsletterRateLimited);
      else if (response.ok) { setStatus(messages.footerNewsletterThanks); form.reset(); }
      else setStatus(messages.newsletterSubmissionFailed);
    } catch {
      setStatus(messages.newsletterSubmissionFailed);
    } finally {
      setIsSubmitting(false);
    }
  }

  return (
    <form className={styles.newsletterForm} onSubmit={handleSubmit}>
      <label className="visually-hidden" htmlFor="footer-newsletter-email">{messages.newsletterEmailPlaceholder}</label>
      <div className={styles.newsletterRow}>
        <input id="footer-newsletter-email" name="email" type="email" required autoComplete="email" placeholder={messages.newsletterEmailPlaceholder} />
        <button type="submit" disabled={isSubmitting} aria-busy={isSubmitting}>{isSubmitting ? messages.loading : messages.newsletterSignUp}</button>
      </div>
      <p className={styles.newsletterConsent}>{messages.newsletterConsent}</p>
      <p className={styles.newsletterStatus} role="status" aria-live="polite">{status}</p>
    </form>
  );
}
