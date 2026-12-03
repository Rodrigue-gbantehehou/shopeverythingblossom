"use client";

import { useState, type FormEvent } from "react";
import { getMessages, type Locale } from "@/lib/i18n";
import pageStyles from "@/app/(store)/[locale]/[page]/page.module.css";
import styles from "./contact-form.module.css";

type Status = "idle" | "sending" | "sent" | "error" | "limited";

function apiBaseUrl() {
  return (process.env.NEXT_PUBLIC_API_BASE_URL ?? process.env.API_BASE_URL ?? "http://localhost:8000").replace(/\/$/, "");
}

export function ContactForm({ locale }: { locale: Locale }) {
  const messages = getMessages(locale);
  const [status, setStatus] = useState<Status>("idle");

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setStatus("sending");
    const form = event.currentTarget;
    const data = new FormData(form);
    try {
      const response = await fetch(`${apiBaseUrl()}/api/v1/contact/messages?lang=${locale}`, {
        method: "POST",
        headers: { Accept: "application/json", "Content-Type": "application/json" },
        body: JSON.stringify({
          name: data.get("name"),
          email: data.get("email"),
          subject: data.get("subject"),
          message: data.get("message"),
          website: data.get("website"),
        }),
        cache: "no-store",
      });
      if (response.status === 429) {
        setStatus("limited");
        return;
      }
      if (!response.ok) throw new Error("contact_request_failed");
      form.reset();
      setStatus("sent");
    } catch {
      setStatus("error");
    }
  }

  const statusMessage = status === "sent" ? messages.contactFormSuccess
    : status === "limited" ? messages.contactFormRateLimited
      : status === "error" ? messages.contactFormError : "";

  return (
    <form className={pageStyles.contactFieldset} onSubmit={submit} aria-busy={status === "sending"}>
      <label className={pageStyles.formField}>
        <span>{messages.contactName}</span>
        <div className="floating-underline underline-1 input-icon-left">
          <span className="input-group-text"><i className="feather icon-user" aria-hidden="true" /></span>
          <input name="name" type="text" className="form-control" autoComplete="name" maxLength={160} required />
        </div>
      </label>
      <label className={pageStyles.formField}>
        <span>{messages.email}</span>
        <div className="floating-underline underline-1 input-icon-left">
          <span className="input-group-text"><i className="feather icon-mail" aria-hidden="true" /></span>
          <input name="email" type="email" className="form-control" autoComplete="email" maxLength={190} required />
        </div>
      </label>
      <label className={pageStyles.formField}>
        <span>{messages.contactSubject}</span>
        <div className="floating-underline underline-1">
          <input name="subject" type="text" className="form-control" maxLength={180} required />
        </div>
      </label>
      <label className={pageStyles.formField}>
        <span>{messages.message}</span>
        <div className="floating-underline underline-1">
          <textarea name="message" className="form-control" rows={5} maxLength={20000} required />
        </div>
      </label>
      <div className={styles.honeypot} aria-hidden="true">
        <label>Leave this field empty<input name="website" type="text" tabIndex={-1} autoComplete="off" /></label>
      </div>
      {statusMessage && <p role={status === "error" || status === "limited" ? "alert" : "status"} className={status === "sent" ? styles.success : styles.error}>{statusMessage}</p>}
      <button className={styles.submit} type="submit" disabled={status === "sending"}>
        {status === "sending" ? messages.contactFormSending : messages.contactFormSubmit}
      </button>
    </form>
  );
}
