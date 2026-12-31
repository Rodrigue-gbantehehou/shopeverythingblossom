"use client";

import Image from "next/image";
import { usePathname } from "next/navigation";
import { useEffect, useRef, useState, type FormEvent } from "react";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import styles from "./newsletter-modal.module.css";

/* The popup shows at most once every 30 days, and never again after a subscription. */
const POPUP_KEY = "seb_newsletter_popup";
const POPUP_PAUSE_DAYS = 30;

function newsletterPopupAllowed(): boolean {
  try {
    const raw = window.localStorage.getItem(POPUP_KEY);
    if (!raw) return true;
    const saved = JSON.parse(raw) as { state?: string; at?: number };
    if (saved.state === "subscribed") return false;
    return typeof saved.at !== "number" || Date.now() - saved.at > POPUP_PAUSE_DAYS * 24 * 60 * 60 * 1000;
  } catch {
    return true;
  }
}

function rememberNewsletterPopup(state: "shown" | "dismissed" | "subscribed") {
  try {
    window.localStorage.setItem(POPUP_KEY, JSON.stringify({ state, at: Date.now() }));
  } catch {
    // Private browsing can block storage; the in-memory "dismissed" state still applies.
  }
}

export function NewsletterModal({ locale }: { locale: Locale }) {
  const messages = getMessages(locale);
  const pathname = usePathname();
  const dialogRef = useRef<HTMLDialogElement>(null);
  const [isOpen, setIsOpen] = useState(false);
  const [dismissed, setDismissed] = useState(false);
  const [status, setStatus] = useState("");
  const [isSubmitting, setIsSubmitting] = useState(false);

  useEffect(() => {
    if (pathname.includes("/admin/") || pathname.endsWith("/admin") || ["/checkout", "/account/login", "/register", "/forgot-password", "/reset-password", "/verify-email", "/newsletter/unsubscribe"].some((route) => pathname.endsWith(route))) return;
    if (dismissed || !newsletterPopupAllowed()) return;
    // Never stack the offer on top of the cookie banner: wait for the visitor's cookie choice first.
    let timeoutId: number | undefined;
    const schedule = () => { window.clearTimeout(timeoutId); timeoutId = window.setTimeout(() => { setIsOpen(true); rememberNewsletterPopup("shown"); }, 8000); };
    const hasCookieChoice = document.cookie.split("; ").some((part) => part.startsWith("seb_cookie_preferences="));
    if (hasCookieChoice) schedule();
    window.addEventListener("seb:cookie-preferences-saved", schedule);
    return () => { window.clearTimeout(timeoutId); window.removeEventListener("seb:cookie-preferences-saved", schedule); };
  }, [dismissed, pathname]);

  useEffect(() => {
    const dialog = dialogRef.current;
    if (!dialog) return;
    if (isOpen && !dialog.open) dialog.showModal();
    if (!isOpen && dialog.open) dialog.close();
  }, [isOpen]);

  useEffect(() => {
    const openNewsletter = () => { setDismissed(true); setIsOpen(true); };
    window.addEventListener("blossom:open-newsletter", openNewsletter);
    return () => window.removeEventListener("blossom:open-newsletter", openNewsletter);
  }, []);

  function closeModal() {
    setDismissed(true);
    setIsOpen(false);
    rememberNewsletterPopup("dismissed");
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (isSubmitting) return;

    const form = event.currentTarget;
    const formData = new FormData(form);
    const email = String(formData.get("email") ?? "");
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

      if (response.status === 429) {
        setStatus(messages.newsletterRateLimited);
      } else if (response.ok) {
        setStatus(messages.newsletterPendingEmailDelivery);
        form.reset();
        rememberNewsletterPopup("subscribed");
      } else {
        setStatus(messages.newsletterSubmissionFailed);
      }
    } catch {
      setStatus(messages.newsletterSubmissionFailed);
    } finally {
      setIsSubmitting(false);
    }
  }

  return (
    <dialog
      ref={dialogRef}
      className={styles.dialog}
      aria-labelledby="newsletter-title"
      aria-describedby="newsletter-description newsletter-disclaimer"
      onCancel={(event) => { event.preventDefault(); closeModal(); }}
      onClick={(event) => { if (event.target === event.currentTarget) closeModal(); }}
    >
      <div className={styles.modal}>
        <div className={styles.imagePanel}>
          <Image
            src="/images/campaign/hero-african-beauty-portrait.jpg"
            alt={messages.newsletterPortraitAlt}
            fill
            sizes="(max-width: 680px) 100vw, 42vw"
            priority
          />
          <span className={styles.imageAccent} aria-hidden="true">−10%</span>
        </div>

        <section className={styles.content}>
          <button className={styles.closeButton} type="button" onClick={closeModal} aria-label={messages.closeNewsletter}>
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" /></svg>
          </button>
          <p className={styles.eyebrow}>{messages.newsletterEyebrow}</p>
          <h2 id="newsletter-title">{messages.newsletterTitle}</h2>
          <p id="newsletter-description" className={styles.description}>{messages.newsletterDescription}</p>

          <form className={styles.form} onSubmit={handleSubmit} aria-busy={isSubmitting}>
            <label className={styles.emailLabel} htmlFor="newsletter-email">{messages.email}</label>
            <input id="newsletter-email" name="email" type="email" autoComplete="email" placeholder={messages.newsletterEmailPlaceholder} required />
            <button className={styles.submitButton} type="submit" disabled={isSubmitting}>{isSubmitting ? messages.loading : messages.newsletterSignUp}</button>
            {status && <p className={styles.status} role="status">{status}</p>}
          </form>

          <p id="newsletter-disclaimer" className={styles.disclaimer}>{messages.newsletterOfferDisclaimer}</p>
          <p className={styles.consent}>{messages.newsletterConsent}</p>
        </section>
      </div>
    </dialog>
  );
}
